<?php

namespace App\Http\Controllers\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MarketDraft;
use App\Services\Marketplace\ApplicationForm;
use App\Services\Marketplace\ApplicationQuestionMapper;
use App\Services\Marketplace\ApplicationSources;
use App\Services\Marketplace\ApplicationTracker;
use App\Services\Marketplace\MakerEventDirectory;
use App\Services\Marketplace\MakerPlusAccess;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\ShopImportWebsite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ApplicationAssistantController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex'];

    private const META = ['name' => 'required|string|max:150', 'organizer' => 'nullable|string|max:100', 'season' => 'nullable|string|max:80',
        'deadline' => 'nullable|date_format:Y-m-d', 'event_date' => 'nullable|date_format:Y-m-d', 'decision' => 'nullable|date_format:Y-m-d',
        'entry_fee' => 'nullable|decimal:0,2|min:0|max:100000', 'booth_fee' => 'nullable|decimal:0,2|min:0|max:100000',
        'extras' => 'nullable|decimal:0,2|min:0|max:100000', 'notes' => 'nullable|string|max:2500'];

    private const DATES = ['dates' => 'nullable|array|max:40', 'dates.*' => 'integer|min:1|distinct'];

    public function __construct(private MarketplaceAccess $access, private MakerPlusAccess $plus,
        private ApplicationForm $form, private ApplicationTracker $tracker, private ApplicationSources $sources) {}

    private function owner(Request $request, int $id, bool $write = false, bool $lock = false): array
    {
        abort_if($request->attributes->has('studio_maker'), 403);
        $member = $this->access->identity($request);
        abort_unless($member, 403);
        $owner = $member->id;
        $maker = Maker::whereIn('status', MakerPlusAccess::workspaceStatuses($request, $member))->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        abort_unless($maker->memberships()->where('identity_id', $owner)->where('active', true)->where('role', 'owner')
            ->when($lock, fn ($q) => $q->lockForUpdate())->first(), 403);
        $active = config('marketplace.applications') && $this->plus->planningActive($maker);
        abort_if($write && ! $active, 403);

        return [$maker, $owner, $active];
    }

    public function index(Request $request, int $id, ApplicationQuestionMapper $mapper, MakerEventDirectory $directory)
    {
        [$maker,$owner,$active] = $this->owner($request, $id);
        $drafts = MarketDraft::forOwner($id, $owner)->latest('updated_at')->paginate(15);
        $dates = $active ? $this->tracker->dates($maker, $owner) : [];
        $selected = $dates[$request->integer('market')] ?? null;
        $guide = null;
        if ($active && $request->has('guide')) {
            abort_unless(is_string($request->query('guide')) && is_string($request->query('day')), 404);
            $guide = $directory->application($maker, $this->access->identity($request), $dates, $request->query('guide'), $request->query('day'));
            $selected = $guide['linked'];
        }
        if ($selected && (! $selected['external'] || $selected['closed'] || $selected['official'])) {
            $selected = null;
        }
        $ai = $mapper->enabled();

        return response()->view('marketplace.assistant.index', compact('maker', 'drafts', 'active', 'selected', 'dates', 'ai', 'guide'), 200, self::HEADERS);
    }

    public function show(Request $request, int $id, string $draft, ApplicationQuestionMapper $mapper)
    {
        [$maker,$owner,$active] = $this->owner($request, $id);
        $app = MarketDraft::forOwner($id, $owner)->findOrFail($draft);
        $dates = $active ? $this->tracker->dates($maker, $owner) : [];
        $data = $app->details;
        $ai = $mapper->enabled();
        $prefill = $active && ! $app->submitted_at && ! $data['check'] && empty($data['full']) && empty($data['unverified'])
            ? $this->form->prefill($data['url'] ?? '', $data['answers']) : null;

        return response()->view('marketplace.assistant.show', compact('maker', 'app', 'data', 'dates', 'active', 'prefill', 'ai'), 200, self::HEADERS);
    }

    /** Resolve only after explicit consent. Never put answers into a link a browser could prefetch. */
    public function share(Request $request, int $id, string $draft)
    {
        [, $owner] = $this->owner($request, $id, true);
        $app = MarketDraft::forOwner($id, $owner)->findOrFail($draft);
        $data = $app->details;
        if ($app->submitted_at || $app->version !== $request->integer('reviewed_version')
            || $data['check'] || ! empty($data['full']) || ! empty($data['unverified'])) {
            throw ValidationException::withMessages(['reviewed_version' => 'Check your latest saved answers before sharing.']);
        }
        $url = $this->form->prefill($data['url'] ?? '', $data['answers']);
        abort_unless($url, 409);

        return redirect()->away($url, 303, self::HEADERS);
    }

    public function download(Request $request, int $id, string $draft, string $file)
    {
        [, $owner, $active] = $this->owner($request, $id);
        $data = MarketDraft::forOwner($id, $owner)->findOrFail($draft)->details;
        abort_if($file === 'copy' && (! $active || $data['check'] || ! empty($data['full']) || ! empty($data['unverified'])), 403);

        return $this->sources->download($data, $file);
    }

    public function store(Request $request, int $id)
    {
        [$maker,$owner] = $this->owner($request, $id, true);
        $values = $request->validate(self::META + self::DATES + [
            'url' => 'nullable|string|max:1800', 'pdf' => 'nullable|file|mimes:pdf|max:5120', 'blank' => 'nullable|boolean', 'ai' => 'nullable|boolean',
        ]);
        $dates = $values['dates'] ?? [];
        $links = $dates ? $this->tracker->snapshot($this->tracker->dates($maker, $owner), $dates) : [];
        $url = $values['url'] ?? (array_values($links)[0]['url'] ?? null);
        $upload = $request->file('pdf')?->get();
        if ($upload !== null && ! str_starts_with($upload, '%PDF-')) {
            throw ValidationException::withMessages(['pdf' => 'Choose a blank PDF.']);
        }
        if (($url && ! ShopImportWebsite::url($url, true)) || (! $upload && ! $url)) {
            throw ValidationException::withMessages(['url' => 'Use a secure https:// link or a blank PDF.']);
        }
        $listed = ! $upload && $url && in_array($url, array_column($links, 'url'), true);
        sort($dates, SORT_NUMERIC);
        $key = hash('sha256', ($upload ?: $url)."\n".implode(',', $dates)."\n".($values['season'] ?? ''));
        [$map,$pdf] = $this->sources->inspect($upload, $url, $request->boolean('blank'), $request->boolean('ai'), $listed);
        $data = array_intersect_key($values, self::META) + ['dates' => $links, 'url' => $url, 'files' => [], 'key' => $key, 'check' => [],
            'checked' => $map ? now()->toIso8601String() : null];
        $data = $this->form->merge($data, ! empty($map['fields']) ? $map : $this->form->manual(), $this->form->defaults($maker, $owner));

        return $this->persist($request, $id, null, function ($maker, $owner, $draft, &$created) use ($data, $pdf, $id, $key) {
            $all = MarketDraft::forOwner($id, $owner);
            if ($existing = $all->lazyById(15)->first(fn ($record) => $record->details['key'] === $key)) {
                return $existing;
            }
            if ($all->count() >= 365) {
                throw ValidationException::withMessages(['name' => 'You have reached 365 saved applications. Contact support to archive old seasons.']);
            }
            if ($pdf) {
                $data['files']['original'] = $created[] = $this->sources->write($id, $draft->id, $pdf);
            }
            $draft->details = $data;

            return $draft;
        });
    }

    public function update(Request $request, int $id, string $draft)
    {
        [, $owner] = $this->owner($request, $id, true);
        $current = MarketDraft::forOwner($id, $owner)->findOrFail($draft);
        $values = $request->validate([
            'version' => 'required|integer|min:1', 'action' => 'required|in:answers,submit,undo,recheck,dates,receipt,document,details',
            'pdf' => 'nullable|file|mimes:pdf|max:5120', 'attachment' => 'required_if:action,receipt,document|file|mimes:pdf,png,jpg,jpeg|max:5120',
            'expires' => 'nullable|date_format:Y-m-d', 'answers' => 'nullable|array|max:150', 'answers.*' => 'nullable|string|max:3500',
            'cursor' => 'nullable|string|max:150', 'ai' => 'nullable|boolean', 'blank' => 'nullable|boolean', 'review' => 'nullable|array|max:150', 'review.*' => 'string|max:150',
        ] + self::DATES + ($request->input('action') === 'details' ? self::META : []));
        $action = $values['action'];
        $check = null;
        if ($action === 'recheck') {
            abort_if($current->submitted_at, 409);
            $data = $current->details;
            $bytes = $request->file('pdf')?->get();
            if ($bytes && ! str_starts_with($bytes, '%PDF-')) {
                throw ValidationException::withMessages(['pdf' => 'Choose a blank PDF.']);
            }
            if (! $bytes && ! $request->boolean('blank') && isset($data['files']['original'])) {
                $bytes = $this->sources->read($data['files']['original']);
            }
            $check = $this->sources->inspect($bytes, $data['url'], $request->boolean('blank'), $request->boolean('ai'), false);
        }

        return $this->persist($request, $id, $draft, function ($maker, $owner, $record, &$created) use ($action, $request, $values, $check) {
            $data = $record->details;
            if (in_array($action, ['submit', 'undo'], true)) {
                $this->tracker->submit($record, $maker, $action === 'undo');

                return $record;
            }
            abort_if($record->submitted_at && ! in_array($action, ['receipt', 'details']), 409);
            if ($action === 'answers') {
                foreach ($data['fields'] as $field) {
                    $key = $field['id'];
                    if ($field['type'] === 'manual' || ! array_key_exists($key, $values['answers'] ?? [])) {
                        continue;
                    }
                    $value = $values['answers'][$key] ?? '';
                    if (($field['type'] === 'checkbox' && ! in_array($value, ['', '0', '1'], true))
                        || (! empty($field['choices']) && $value !== '' && ! in_array($value, $field['choices'], true))) {
                        throw ValidationException::withMessages(['answers' => 'Review the available choices before saving.']);
                    }
                    $data['answers'][$key] = $value;
                }
                foreach ($values['review'] ?? [] as $key) {
                    unset($data['check'][$key]);
                }
                if (! $data['check']) {
                    $data['full'] = false;
                }
            } elseif ($action === 'details') {
                $data = array_replace($data, array_intersect_key($values, self::META));
            } elseif ($action === 'dates') {
                $ids = $values['dates'] ?? [];
                $choices = $this->tracker->dates($maker, $owner);
                $data['dates'] = $this->tracker->relink($choices, $ids, $data['dates']);
            } elseif ($action === 'recheck') {
                [$map,$bytes] = $check;
                $data['checked'] = now()->toIso8601String();
                if (empty($map['fields'])) {
                    $data['warning'] = 'Could not verify this version. Your last answers are saved. Check the organizer’s form.';
                    $data['unverified'] = true;
                } else {
                    unset($data['unverified']);
                    if ($bytes && ($data['fingerprint'] ?? null) !== $map['fingerprint']) {
                        if (isset($data['files']['original'])) {
                            $data['files']['previous'] = $data['files']['original'];
                        }
                        $data['files']['original'] = $created[] = $this->sources->write($maker->id, $record->id, $bytes);
                    }
                    $data = $this->form->merge($data, $map, $this->form->defaults($maker, $owner));
                }
            } elseif (in_array($action, ['receipt', 'document'], true)) {
                abort_if($action === 'receipt' && ! $record->submitted_at, 409);
                $data['files'][$action] = $created[] = $this->sources->write($maker->id, $record->id, $request->file('attachment')->get());
                if ($action === 'document') {
                    $data['expires'] = $values['expires'] ?? null;
                }
            }
            if (isset($values['cursor']) && in_array($values['cursor'], array_column($data['fields'], 'id'), true)) {
                $data['cursor'] = $values['cursor'];
            }
            $record->details = $data;

            return $record;
        });
    }

    private function persist(Request $request, int $id, ?string $uuid, callable $apply)
    {
        $created = [];
        try {
            $record = DB::transaction(function () use ($request, $id, $uuid, $apply, &$created) {
                [$maker,$owner] = $this->owner($request, $id, true, true);
                $record = $uuid ? MarketDraft::forOwner($id, $owner)->lockForUpdate()->findOrFail($uuid)
                    : new MarketDraft(['id' => (string) Str::uuid(), 'maker_id' => $id, 'identity_id' => $owner, 'version' => 0]);
                if ($uuid) {
                    $action = $request->input('action');
                    if (($action === 'submit' && $record->submitted_at) || ($action === 'undo' && ! $record->submitted_at)) {
                        return $record;
                    }
                    if ($record->version !== $request->integer('version')) {
                        throw ValidationException::withMessages(['version' => 'This draft changed on another device. Reload before editing.']);
                    }
                }
                $before = $record->details['files'] ?? [];
                $updated = $apply($maker, $owner, $record, $created);
                if ($updated !== $record) {
                    return $updated;
                }
                $record->version++;
                $record->save();
                $retired = array_diff($before, $record->details['files']);
                if ($retired) {
                    DB::afterCommit(fn () => rescue(fn () => Storage::disk('local')->delete(array_values($retired))));
                }

                return $record;
            });
        } catch (Throwable $error) {
            foreach ($created as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return $request->expectsJson() ? response()->json(['version' => $record->version], 200, self::HEADERS)
            : redirect()->route('marketplace.public.assistant.show', [$id, $record->id]);
    }
}
