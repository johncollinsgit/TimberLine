<?php

namespace App\Services\Marketplace;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ApplicationSources
{
    public function __construct(
        private ApplicationForm $form,
        private ApplicationPdf $pdf,
        private ShopImportWebsite $web,
    ) {}

    public function read(string $path): string
    {
        $data = Storage::disk('local')->get($path);
        abort_unless(is_string($data), 404);

        return Crypt::decryptString($data);
    }

    public function write(int $shop, string $id, string $bytes): string
    {
        $path = 'market-applications/'.$shop.'/'.$id.'/'.Str::uuid();
        if (! Storage::disk('local')->put($path, Crypt::encryptString($bytes))) {
            throw ValidationException::withMessages(['file' => 'Upload interrupted. Your draft is unchanged. Try again.']);
        }

        return $path;
    }

    /** Only owner-confirmed blank questions may be suggested. A private upload is never a shared template. */
    public function inspect(?string $bytes, ?string $url, bool $check, bool $ai, bool $listed): array
    {
        if ($bytes === null && $url && $check && ! preg_match('~^https://(?:[^/]+\.)?(?:eventeny\.com|forms\.gle|docs\.google\.com)/~i', $url)) {
            $bytes = $this->web->blankApplication($url);
        }
        if (! $bytes) {
            return [null, null];
        }
        $isPdf = str_starts_with($bytes, '%PDF-');
        $inspect = fn () => $isPdf ? $this->pdf->inspect($bytes, $ai) : $this->form->website($bytes, $ai);
        $map = $listed && $url && ShopImportWebsite::url($url) === $url
            ? Cache::remember('market-blank:v1:'.(int) $ai.':'.hash('sha256', $url."\n".$bytes), now()->addDays(7), $inspect)
            : $inspect();

        return [$map, $isPdf ? $bytes : null];
    }

    public function download(array $data, string $file)
    {
        $path = $data['files'][$file === 'copy' ? 'original' : $file] ?? null;
        abort_unless($path, 404);
        $bytes = $this->read($path);
        if ($file === 'copy') {
            abort_unless(($data['fillable'] ?? false) && ($data['fingerprint'] ?? null) === hash('sha256', $bytes), 409);
            $allowed = collect($data['fields'])->where('type', '!=', 'manual')->keyBy('id')->all();
            $bytes = $this->pdf->fill($bytes, array_intersect_key($data['answers'], $allowed));
        }
        $ext = str_starts_with($bytes, '%PDF-') ? 'pdf' : (str_starts_with($bytes, "\x89PNG") ? 'png' : 'jpg');

        return response($bytes, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="application-'.$file.'.'.$ext.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
