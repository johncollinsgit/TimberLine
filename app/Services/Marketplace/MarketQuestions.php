<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\MarketCall;
use Illuminate\Validation\ValidationException;

class MarketQuestions
{
    public const SLOTS = ['work_1', 'work_2', 'work_3', 'booth', 'process'];

    public static function fields(): array
    {
        $craft = 'Your work';
        $setup = 'Booth and access';
        $food = 'Food and drink';
        $event = 'On the day';
        $checklist = 'Documents';
        $catalog = [
            'biography' => [$craft, 'Short artist or business biography', 'How did you get started, and where do you work?', true],
            'process' => [$craft, 'Materials and techniques', 'Describe the materials and steps behind your work.', true],
            'originality' => [$craft, 'Original work and reproductions', 'Explain which parts you make, print or source, including any production partners.', true],
            'price_range' => [$craft, 'Usual price range', 'Include the lowest and highest prices shoppers can expect.', true, 'text'],
            'social' => [$craft, 'Public shop or social handle', 'Use a public shop name, link or handle. Never share sign-in details.', true, 'text'],
            'portfolio_set' => [$craft, 'Five jury photos', 'Three pieces of work, one booth display and one photo of you making the work.', false, 'photos'],
            'contact' => [$event, 'Event contact', 'Who will be on site? Give their preferred business contact method.', false, 'text'],
            'stall' => [$setup, 'Space requested', 'Choose your preferred footprint. Check the event terms for sizes and costs.', false, 'select', ['Single', 'Double', 'Other footprint']],
            'placement' => [$setup, 'Placement and access requests', 'Include any corner, aisle, indoor or accessibility needs. Requests are subject to availability.', false],
            'power' => [$setup, 'Electricity and equipment', 'List equipment, voltage and total amperage, or say no power needed. Check availability with the organizer.', false],
            'water' => [$setup, 'Water needs', 'Describe any water connection or disposal needs.', false],
            'menu' => [$food, 'Menu and prices', 'List each item or drink and its price for this event.', false],
            'heat' => [$food, 'Food preparation', 'Describe your setup so the organizer can follow up about equipment.', false, 'select', ['Prepackaged only', 'Cold preparation', 'Electric cooking', 'Open flame', 'Other or mixed']],
            'permits' => [$checklist, 'Permit and license readiness', 'Give the current status only. Keep tax IDs and document numbers out of the form.', false, 'select', ['Ready', 'In progress', 'Need organizer guidance', 'Does not apply']],
            'insurance' => [$checklist, 'Certificate of insurance readiness', 'The organizer will arrange any proof separately. Leave out policy numbers.', false, 'select', ['Available', 'Can request a certificate', 'Need organizer guidance', 'Does not apply']],
            'load_in' => [$event, 'Load-in needs', 'Include vehicle type, trailer length or extra unloading time. Leave out plate numbers.', false],
            'badges' => [$event, 'Vendor passes', 'How many helpers or badges will you need?', false, 'text'],
            'demo' => [$event, 'Demonstration plans', 'What can visitors watch or try? Include any extra setup needs.', false],
            'previous' => [$event, 'Previous appearances', 'Have you shown at this event before? Which years?', false, 'text'],
            'notes' => [$event, 'Other requests for the organizer', 'Leave out bank, payment, medical and identity document information.', false],
        ];
        $fields = [];
        foreach ($catalog as $code => $item) {
            [$group, $label, $hint, $reusable] = $item;
            $fields[$code] = compact('group', 'label', 'hint', 'reusable') + ['type' => $item[4] ?? 'textarea', 'options' => $item[5] ?? []];
        }

        return $fields;
    }

    public static function details(MarketCall $call, array $data): array
    {
        $current = $call->details ?? [];
        $settings = array_intersect_key($data, array_flip(['url', 'terms', 'categories', 'question', 'rows', 'columns', 'fee']));
        $settings += array_intersect_key($current, array_flip(['setup', 'booth_policy']));
        if (isset($current['layout_labels'])) {
            $settings['layout_labels'] = $current['layout_labels'];
        }
        if ($data['mode'] !== 'hosted') {
            // Retain the last form for invited revisions without opening the call to new submissions.
            return array_replace($settings, array_intersect_key($current, array_flip(['terms', 'categories', 'question', 'fee', 'requirements', 'extra_questions'])));
        }
        $settings['requirements'] = array_filter($data['requirements'] ?? [], fn ($mode) => in_array($mode, ['optional', 'required'], true));
        $settings['extra_questions'] = array_values(array_filter($data['extra_questions'] ?? [], fn ($q) => filled($q)));
        $questions = array_filter([$settings['question'] ?? null, ...$settings['extra_questions']], fn ($q) => filled($q));
        if (collect($questions)->map(fn ($q) => mb_strtolower(trim($q)))->uniqueStrict()->count() !== count($questions)) {
            throw ValidationException::withMessages(['extra_questions' => 'Give each question a different prompt.']);
        }

        return $settings;
    }

    public static function reusable(): array
    {
        return array_filter(self::fields(), fn ($field) => $field['reusable']);
    }

    /** Only standard fields this owner has submitted for this shop can carry over. */
    public static function previous(int $maker, int $identity, array $eligible, bool $needCategory): array
    {
        $eligible = array_intersect_key(self::reusable(), $eligible);
        $answers = [];
        $category = null;
        $prior = MakerApplication::where('maker_id', $maker)
            ->whereNotNull('submitted_at')->where('status', '!=', 'withdrawn')->latest('submitted_at')
            ->orderByDesc('id')->select('submission')->lazy(15);
        foreach ($prior as $entry) {
            $snapshot = $entry->submission;
            if (($snapshot['identity_id'] ?? null) !== $identity) {
                continue;
            }
            $category ??= $snapshot['category'] ?? null;
            foreach ($eligible as $code => $field) {
                $previous = $snapshot['responses'][$code] ?? null;
                if (($previous['label'] ?? null) === $field['label'] && filled($previous['value'] ?? null)) {
                    $answers[$code] = $previous['value'];
                    unset($eligible[$code]);
                }
            }
            if (! $eligible && (! $needCategory || filled($category))) {
                break;
            }
        }

        return compact('category', 'answers');
    }

    /** Save a snapshot so editing a call never changes the meaning of a submitted answer. */
    public static function snapshot(MarketCall $call, array $data, array $gallery): array
    {
        $submitting = $data['action'] === 'submit';
        $fields = self::fields();
        $requirements = $call->details['requirements'] ?? [];
        $questions = $call->details['extra_questions'] ?? [];
        $answers = $data['answers'] ?? [];
        $extra = $data['extra_answers'] ?? [];
        $errors = $responses = $custom = $jury = [];
        if (array_diff_key($answers, $requirements) || array_key_exists('portfolio_set', $answers)) {
            $errors['answers'] = 'Some fields are no longer requested. Refresh this application.';
        }
        if (array_diff_key($extra, $questions)) {
            $errors['extra_answers'] = 'The organizer’s questions have changed. Refresh this application.';
        }
        foreach ($requirements as $key => $mode) {
            if ($key === 'portfolio_set') {
                continue;
            }
            $field = $fields[$key];
            $value = $answers[$key] ?? null;
            $required = $mode === 'required';
            if ($submitting && $required && blank($value)) {
                $errors['answers.'.$key] = 'Please complete “'.$field['label'].'”.';
            } elseif (filled($value) && $field['options'] && ! in_array($value, $field['options'], true)) {
                $errors['answers.'.$key] = 'Choose a listed option for “'.$field['label'].'”.';
            }
            if (filled($value)) {
                $responses[$key] = ['label' => $field['label'], 'value' => $value, 'required' => $required];
            }
        }
        foreach ($questions as $index => $label) {
            $value = $extra[$index] ?? null;
            if ($submitting && blank($value)) {
                $errors['extra_answers.'.$index] = 'Answer the organizer’s question about “'.$label.'”.';
            }
            $custom[] = compact('label', 'value');
        }
        foreach (self::SLOTS as $slot) {
            if (filled($data['jury_photos'][$slot] ?? null)) {
                $jury[$slot] = $data['jury_photos'][$slot];
            }
        }
        if (isset($requirements['portfolio_set'])) {
            if (! empty($data['photos']) || array_diff($jury, array_keys($gallery)) || count($jury) !== count(array_unique($jury))) {
                $errors['jury_photos'] = 'Choose different photos from your current shop gallery for each purpose.';
            } elseif ($submitting && ($jury || $requirements['portfolio_set'] === 'required') && count($jury) !== count(self::SLOTS)) {
                $errors['jury_photos'] = 'Choose three work photos, one booth photo and one photo of you at work.';
            }
        } elseif ($jury) {
            $errors['jury_photos'] = 'This date does not request a jury photo set.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['responses' => $responses, 'custom' => $custom, 'jury_photos' => $jury, 'photos' => array_values($jury ?: ($data['photos'] ?? []))];
    }
}
