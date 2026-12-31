<?php

namespace App\Services\Marketplace;

use Illuminate\Support\Str;

/** Check only this preview. Never change catalog copy, inventory, or option keys. */
final class ImportChecks
{
    public function inspect(array $items, ?array $catalog = null): array
    {
        $groups = collect($items)->groupBy('product');
        // Other products still help spot copied descriptions and spelling mistakes.
        // Only the options on this screen can generate a warning.
        $context = $catalog === null ? $groups : collect($catalog)->groupBy('product');
        $phrases = $menus = $notes = [];
        foreach ($context as $id => $rows) {
            $item = $rows->first();
            $title = $this->words($item['title']);
            $words = explode(' ', $title);
            // Index adjacent nouns once instead of comparing all descriptions pairwise.
            for ($i = 0; $i < count($words) - 1; $i++) {
                $pair = $words[$i].' '.$words[$i + 1];
                if (strlen($pair) >= 8) {
                    $phrases[$pair][$id] = $item['title'];
                }
            }
            $options = [];
            foreach ($rows as $row) {
                $opt = trim($row['option'] ?? '');
                if ($opt !== '' && mb_strlen($opt) <= 50 && preg_match('/^[a-z ]+$/iD', $opt)) {
                    $options[strtolower($opt)] = $opt;
                }
            }
            if (count($options) >= 5) {
                foreach ($options as $key => $label) {
                    $menus[$key][$id] = $label;
                }
            }
        }
        // A rare spelling that differs by one letter from a nearly identical option menu.
        foreach ($groups as $id => $rows) {
            $item = $rows->first();
            $title = $this->words($item['title']);
            $first = $this->words(mb_substr($item['description'] ?? '', 0, 90));
            if ($first === '') {
                $first = $title;
            }
            $tokens = explode(' ', $first);
            for ($i = 0; $i < min(5, count($tokens) - 1); $i++) {
                $pair = $tokens[$i].' '.$tokens[$i + 1];
                $matches = $phrases[$pair] ?? [];
                if (count($matches) !== 1 || isset($matches[$id]) || str_contains($first, $title)) {
                    continue;
                }
                $other = reset($matches);
                $otherText = $this->words(mb_substr($context->get(array_key_first($matches))->first()['description'] ?? '', 0, 90));
                if (str_starts_with($otherText, implode(' ', array_slice($tokens, 0, $i + 2)))) {
                    $notes[$id][] = "The description starts like “{$other}”. Check the product name and ingredients.";
                    break;
                }
            }
            $options = $context->get($id)->pluck('option')->filter()->mapWithKeys(fn ($v) => [strtolower(trim($v)) => trim($v)])->all();
            if (count($options) < 5) {
                continue;
            }
            $peers = [];
            foreach ($options as $key => $value) {
                foreach (array_slice($menus[$key] ?? [], 0, 12, true) as $peer => $_) {
                    if ($peer !== $id) {
                        $peers[$peer] = ($peers[$peer] ?? 0) + 1;
                    }
                }
            }
            foreach ($rows->pluck('option')->filter()->unique() as $label) {
                $label = trim($label);
                $key = strtolower($label);
                if (strlen($key) < 7 || strlen($key) > 50 || count($menus[$key] ?? []) !== 1) {
                    continue;
                }
                foreach (array_slice($peers, 0, 12, true) as $peer => $overlap) {
                    if ($overlap < max(4, count($options) * 0.6)) {
                        continue;
                    }
                    $others = $context->get($peer)->pluck('option')->filter();
                    foreach ($others->take(60) as $candidate) {
                        $other = strtolower(trim($candidate));
                        if (isset($options[$other]) || strlen($other) > 50 || ! preg_match('/^[a-z ]+$/D', $other)) {
                            continue;
                        }
                        if (strlen($other) > strlen($key) && levenshtein($key, $other) === 1) {
                            $notes[$id][] = "Did you mean “{$candidate}” instead of “{$label}”?";
                            break 2;
                        }
                    }
                }
            }
            $photos = $rows->pluck('photo')->filter()->countBy();
            if ($photos->count() >= 3 && $photos->max() >= max(5, $rows->count() * .6)) {
                $notes[$id][] = $photos->max().' options use the same photo. Check the option images.';
            }
        }

        foreach ($groups as $id => $rows) {
            // Only flag fields present in the source schema. Keep the original values intact.
            if ($rows->contains(fn ($row) => array_key_exists('price', $row) && (! is_int($row['price']) || $row['price'] < 1))) {
                $notes[$id][] = 'Check the price before listing.';
            }
            if ($rows->contains(fn ($row) => array_key_exists('photo', $row) && blank($row['photo']))) {
                $notes[$id][] = 'A product photo is missing.';
            }
            $empty = $rows->filter(fn ($row) => ($row['reference']['quantity'] ?? null) === 0);
            if ($empty->count() === $rows->count()) {
                $notes[$id][] = 'Sold out on your website. Confirm stock before selling here.';
            } elseif ($empty->isNotEmpty()) {
                $label = trim((string) ($empty->first()['option'] ?? ''));
                $notes[$id][] = $empty->count() === 1 && $label !== ''
                    ? $label.' is sold out on your website.'
                    : $empty->count().' of '.$rows->count().' options are sold out on your website.';
            }
            $byName = $rows->groupBy(fn ($row) => Str::lower(trim((string) ($row['option'] ?? ''))));
            if ($byName->contains(fn ($group) => $group->pluck('price')->filter(fn ($price) => is_numeric($price))->unique()->count() > 1)) {
                $notes[$id][] = 'The same option has different prices.';
            }
        }

        return $notes;
    }

    private function words(string $text): string
    {
        $text = preg_replace('/\b\d+(?:[.\/]\d+)?\s*(?:fl\s*)?(?:oz|ounce[s]?|ml|lb|gallon[s]?)\b/i', ' ', $text);

        return trim(preg_replace('/[^\pL]+/u', ' ', Str::lower($text)));
    }
}
