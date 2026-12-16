<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\TenantSitePage;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use App\Services\ManagedWebsite\ManagedWebsiteDraftHistory;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsitePageAddresses;
use App\Services\ManagedWebsite\WebsiteThemeArchive;
use App\Services\ManagedWebsite\WebsiteThemeLibrary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StoreThemeController extends Controller
{
    public function __construct(private readonly ManagedWebsiteService $websites, private readonly WebsiteThemeLibrary $library) {}

    private function site(Request $request, bool $write = false): TenantSite
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);
        $site = TenantSite::query()->forTenant($tenant)->when($write, fn ($query) => $query->lockForUpdate())->firstOrFail();
        abort_if(app(ConnectedWebsiteService::class)->connected($site), 409, 'Use your connected website editor.');
        app(ManagedWebsiteDraftHistory::class)->assertActor($site, $request->user());
        abort_unless($write ? $this->websites->editorEnabledFor($tenant) : $this->websites->draftViewingEnabledFor($tenant), 423);

        return $site;
    }

    private function change(Request $request, callable $action): RedirectResponse
    {
        $message = DB::transaction(function () use ($request, $action) {
            $site = $this->site($request, true);

            return $this->websites->withDraftWriteLock($site, fn () => $action($site));
        });

        return redirect()->route('managed-website.index', ['tenant' => $request->attributes->get('current_tenant')->slug])
            ->withFragment('theme-library-heading')->with('status', $message);
    }

    public function download(Request $request, WebsiteThemeArchive $archive): BinaryFileResponse
    {
        $request->validate(['theme' => 'nullable|integer|min:1']);
        $site = $this->site($request);
        $manifest = $request->filled('theme') ? $this->library->saved($site)->findOrFail($request->integer('theme'))->settings['theme_bundle'] : $this->library->snapshot($site);

        return response()->download($archive->export($site, $manifest), (Str::slug($manifest['name']) ?: 'everbranch').'.zip',
            ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
    }

    public function import(Request $request, WebsiteThemeArchive $archive): RedirectResponse
    {
        $request->validate(['theme' => ['required', 'file', 'extensions:zip', 'max:51200']]);
        $written = [];
        try {
            return $this->change($request, function (TenantSite $site) use ($request, $archive, &$written) {
                $manifest = $this->library->validate($archive->import($site, $request->user(), $request->file('theme')->getRealPath(), $written));
                $this->library->store($site, $request->user(), $manifest, $manifest['name']);

                return 'Design added to your library. Review the pages and import notes before editing. Your draft is unchanged.';
            });
        } catch (\Throwable $error) {
            foreach ($written as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    public function duplicate(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'theme' => 'nullable|integer|min:1']);

        return $this->change($request, function ($site) use ($request, $data) {
            $manifest = isset($data['theme']) ? $this->library->saved($site)->findOrFail($data['theme'])->settings['theme_bundle'] : $this->library->snapshot($site);
            $this->library->store($site, $request->user(), $manifest, $data['name']);

            return 'A private copy is saved in your library.';
        });
    }

    public function rename(Request $request, int $theme): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:120']);

        return $this->change($request, function ($site) use ($request, $theme, $data) {
            $saved = $this->library->saved($site)->findOrFail($theme);
            $settings = $saved->settings;
            $settings['theme_name'] = $settings['theme_bundle']['name'] = trim(strip_tags($data['name'])) ?: 'My design';
            $saved->update(['settings' => $settings]);
            $this->websites->recordEvent($site, null, $request->user(), 'site.theme_renamed', ['version_id' => $theme]);

            return 'Design renamed.';
        });
    }

    public function restore(Request $request, int $theme): RedirectResponse
    {
        $data = $request->validate(['revision' => 'required|string|size:64', 'confirmed' => 'accepted',
            'choose_pages' => 'sometimes|accepted', 'pages' => 'required_with:choose_pages|array|list|min:1|max:50',
            'pages.*' => 'required|string|max:160|distinct:strict']);

        return $this->change($request, function ($site) use ($request, $theme, $data) {
            abort_unless(hash_equals($this->library->revision($site), $data['revision']), 409, 'The draft changed. Reload Website to review it first.');
            $this->library->apply($site, $request->user(), $this->library->saved($site)->findOrFail($theme), $data['pages'] ?? null);

            return 'Design applied to your private draft. Your previous design is saved in the library. Review the preview before publishing.';
        });
    }

    public function remove(Request $request, int $theme): RedirectResponse
    {
        $request->validate(['confirmed' => 'accepted']);

        return $this->change($request, function ($site) use ($request, $theme) {
            $saved = $this->library->saved($site)->findOrFail($theme);
            $saved->delete();
            $this->websites->recordEvent($site, null, $request->user(), 'site.theme_removed', ['version_id' => $theme]);

            return 'Saved copy removed. Current drafts and published versions are unchanged.';
        });
    }

    public function address(Request $request, TenantSitePage $page, WebsitePageAddresses $addresses): RedirectResponse
    {
        $data = $request->validate(['slug' => 'required|string|max:160', 'site_version' => 'required|integer|min:1']);
        $addresses->change($this->site($request), $page, $request->user(), $data['slug'], false, (int) $data['site_version']);

        return back()->with('status', $page->published_version_id && $data['slug'] === $page->slug
            ? 'The draft uses your live address again.'
            : 'Draft address updated. Publish to change the public link.');
    }

    public function restorePage(Request $request, TenantSitePage $page, WebsitePageAddresses $addresses): RedirectResponse
    {
        $data = $request->validate(['site_version' => 'required|integer|min:1']);
        $addresses->change($this->site($request), $page, $request->user(), null, false, (int) $data['site_version']);

        return back()->with('status', 'Page restored to the draft. Publish to update the public site.');
    }
}
