<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MarketCall;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ApplicationDetails
{
    public function __construct(private MakerProfile $profile, private MakerPlanStamps $stamps) {}

    /** Called only for a new application or the owner's private settings. */
    public function forShop(Maker $maker, int $owner, ?MarketCall $call = null): array
    {
        $details = $maker->private_details ?? [];
        $saved = $details['application_details'][$owner] ?? [];
        $fields = MarketQuestions::reusable();
        if ($call) {
            $fields = array_intersect_key($fields, array_filter($call->details['requirements'] ?? [],
                fn ($mode) => in_array($mode, ['optional', 'required'], true)));
        }

        $category = $saved['category'] ?? $details['bring_category'] ?? '';
        $answers = array_intersect_key($saved['answers'] ?? [], $fields);
        if (! $saved && ($fields || blank($category))) {
            $previous = MarketQuestions::previous($maker->id, $owner, $fields, blank($category));
            $category = $category ?: $previous['category'];
            $answers = $previous['answers'];
        }
        if ($call && $call->categories()) {
            $category = collect($call->categories())->first(fn ($choice) => mb_strtolower($choice) === mb_strtolower(trim((string) $category)));
        }

        $page = route('marketplace.public.maker', $maker->slug);
        $portfolio = $maker->status === 'approved' && str_starts_with($page, 'https://') ? $page : '';
        $practice = $this->profile->biography($maker)['practice'] ?? null;
        $statement = Str::limit($practice ?: $maker->story, 2500, '');

        return [
            'category' => $category ?? '',
            'statement' => $saved['statement'] ?? $statement,
            'portfolio' => array_key_exists('portfolio', $saved) ? $saved['portfolio'] : $portfolio,
            'answers' => $answers,
            'revision' => $this->stamps->stamp('application-details', [$maker->id, $owner, $saved['version'] ?? 0]),
        ];
    }

    public function save(Maker $maker, int $owner, array $input): void
    {
        $details = $maker->private_details ?? [];
        $version = $details['application_details'][$owner]['version'] ?? 0;
        if (! hash_equals($this->stamps->stamp('application-details', [$maker->id, $owner, $version]), $input['revision'])) {
            throw ValidationException::withMessages(['revision' => 'Application details changed. Reopen them before saving.']);
        }

        $details['application_details'][$owner] = [
            'version' => $version + 1,
            'category' => $input['category'] ?? '',
            'statement' => $input['statement'] ?? null,
            'portfolio' => $input['portfolio'] ?? '',
            'answers' => array_filter($input['answers'] ?? [], fn ($answer) => filled($answer)),
        ];
        $maker->update(['private_details' => $details]);
    }
}
