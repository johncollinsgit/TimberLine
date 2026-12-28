<?php

namespace App\Services\Marketplace;

use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

final class ApplicationPdf
{
    private const MANUAL = 'We could not safely verify this PDF. Keep the original and complete it manually. You can still use your saved answers.';

    public function __construct(private ApplicationQuestionMapper $mapper) {}

    public function inspect(string $bytes, bool $allowAi = false): array
    {
        $result = [
            'fingerprint' => hash('sha256', $bytes), 'fields' => [], 'instructions' => [],
            'fillable' => false, 'warning' => self::MANUAL, 'ai' => false, 'reviewed' => false,
        ];
        $metadata = json_decode($this->run($bytes) ?? '', true, 12);
        if (! is_array($metadata['fields'] ?? null) || ! $metadata['fields']) {
            return $result;
        }

        $reviewed = ($metadata['reviewed'] ?? false) === true;
        $result['reviewed'] = $reviewed;
        $result['instructions'] = $metadata['instructions'];
        $candidates = [];
        foreach ($metadata['fields'] as $index => $field) {
            if ($field['type'] !== 'manual') {
                $result['fillable'] = true;
            }
            if (! $reviewed && $field['type'] === 'text' && ! $field['condition']) {
                $field['key'] = $this->mapper->local($field['label']);
                if (! $field['key']) {
                    $candidates[$index] = $field['label'];
                }
            }
            $result['fields'][] = $field + ['suggested' => false];
        }
        if ($result['fillable']) {
            $result['warning'] = $reviewed ? null : 'Check every page against the original. Printed or conditional requirements may be missing. Complete manual fields yourself.';
        }
        // The reviewed public blank uses the versioned mapping, never an API call.
        if ($allowAi && $candidates) {
            $suggestions = $this->mapper->suggest($candidates);
            foreach ($suggestions as $index => $key) {
                $result['fields'][$index]['key'] = $key;
                $result['fields'][$index]['suggested'] = true;
                $result['ai'] = true;
            }
            if (! $suggestions) {
                $result['warning'] .= ' No AI matches were verified. Review the remaining questions yourself.';
            }
        }

        return $result;
    }

    /** Reinspect the original blank on every export. No source files or credentials are written to disk. */
    public function fill(string $bytes, array $answers): string
    {
        $pdf = $this->run($bytes, $answers);
        if (! $pdf || ! str_starts_with($pdf, '%PDF-')) {
            throw ValidationException::withMessages(['pdf' => 'We could not verify the filled copy. Check for long answers, unsupported characters or conflicting choices. Leave initials, dates and signatures blank. Your original is unchanged.']);
        }

        return $pdf;
    }

    private function run(string $bytes, ?array $answers = null): ?string
    {
        if (! str_starts_with($bytes, '%PDF-') || strlen($bytes) > 5 * 1024 ** 2 || count($answers ?? []) > 100) {
            return null;
        }

        try {
            $env = [];
            foreach (array_keys($_ENV + getenv()) as $name) {
                if (! in_array(strtoupper($name), ['PATH', 'SYSTEMROOT', 'WINDIR', 'SYSTEMDRIVE', 'TEMP', 'TMP'], true)) {
                    $env[$name] = false;
                }
            }
            $payload = ['pdf' => base64_encode($bytes)];
            if ($answers !== null) {
                $payload['answers'] = (object) $answers;
            }
            $process = new Process([
                config('marketplace_applications.python'), '-I', '-B',
                base_path('scripts/marketplace/application-pdf/worker.py'),
            ], base_path(), $env, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 10);
            $process->run();
        } catch (\Throwable) {
            // Timeouts and missing runtime dependencies leave a usable manual draft.
            return null;
        }
        if ($process->isSuccessful()) {
            return $process->getOutput();
        }
        if ($answers !== null) {
            $reason = match ($process->getErrorOutput()) {
                'demo' => 'Choose only one DIY Stage option. Add a description only if you chose Yes.',
                'overflow' => 'An answer is too long for its box. Shorten it before downloading or finish on the original.',
                'characters' => 'An answer contains a line break or characters the PDF font cannot display. Edit the answer or finish on the original.',
                default => null,
            };
            if ($reason) {
                throw ValidationException::withMessages(['pdf' => $reason]);
            }
        }

        return null;
    }
}
