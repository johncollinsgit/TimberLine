<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Str;

/** Maps blank questions only. Never send maker data to an outside form or a model here. */
final class ApplicationForm
{
    public function defaults(Maker $maker, int $owner): array
    {
        $saved = app(ApplicationDetails::class)->forShop($maker, $owner);
        $answers = $saved['answers'];

        return array_filter([
            'name' => $maker->name, 'city' => $maker->city, 'category' => $saved['category'],
            'portfolio' => $saved['portfolio'], 'statement' => $saved['statement'] ?: ($answers['biography'] ?? ''),
            'process' => $answers['process'] ?? '', 'prices' => $answers['price_range'] ?? '',
            'products' => $maker->listings()->publiclyVisible()->orderBy('id')->limit(8)->pluck('title')->implode(', '),
        ], fn ($value) => is_string($value) && filled($value));
    }

    public function manual(): array
    {
        $fields = [];
        foreach (['name' => 'Business name', 'city' => 'Town', 'category' => 'Category', 'statement' => 'About your shop',
            'portfolio' => 'Portfolio', 'products' => 'Products', 'prices' => 'Price range', 'process' => 'How you make them'] as $key => $label) {
            $fields[] = ['id' => $key, 'label' => $label, 'key' => $key, 'type' => 'text', 'required' => false];
        }

        return ['fields' => $fields, 'manual' => true, 'instructions' => [], 'warning' => 'Saved answers only. Check all requirements with the organizer.'];
    }

    public function website(string $html, bool $ai): ?array
    {
        if (blank($html) || ! mb_check_encoding($html, 'UTF-8')) {
            return null;
        }
        $doc = new DOMDocument;
        if (! @$doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }
        $path = new DOMXPath($doc);
        $forms = $path->query('//form[not(@role="search")][not(.//input[@type="password"])]');
        if ($forms->length !== 1) {
            return null;
        }
        $labels = [];
        foreach ($path->query('.//label[@for]', $forms->item(0)) as $label) {
            $labels[$label->getAttribute('for')] = $label->textContent;
        }
        $fields = [];
        foreach ($path->query('.//input | .//select | .//textarea', $forms->item(0)) as $node) {
            $type = strtolower($node->getAttribute('type') ?: $node->tagName);
            if (in_array($type, ['hidden', 'password', 'submit', 'button', 'reset', 'image', 'search'], true)) {
                continue;
            }
            $name = $node->getAttribute('name') ?: $node->getAttribute('id');
            $label = ($labels[$node->getAttribute('id')] ?? '') ?: $node->getAttribute('aria-label')
                ?: $path->evaluate('string(ancestor::label[1])', $node) ?: $node->getAttribute('placeholder') ?: $name;
            $label = Str::limit(Str::squish($label), 180);
            if (blank($label) || $name === '' || count($fields) >= 100) {
                return null;
            }
            $id = 'q'.substr(hash('sha256', $name), 0, 20);
            if (isset($fields[$id]) && $type !== 'radio') {
                // An ambiguous repeated input must never overwrite another answer.
                return null;
            }
            $manual = ! in_array($type, ['input', 'text', 'textarea', 'url', 'select'], true)
                || preg_match('/signature|initials?|terms|password|social security|tax id|credit card|bank|agree|consent|payment|routing/i', $label);
            $choices = [];
            foreach ($path->query('.//option', $node) as $choice) {
                if (count($choices) >= 50) {
                    $manual = true;
                    break;
                }
                $choices[] = Str::limit(Str::squish($choice->textContent), 130);
            }
            if (isset($fields[$id])) {
                $fields[$id]['type'] = 'manual';
                $fields[$id]['key'] = null;
                $fields[$id]['label'] = Str::limit($fields[$id]['label'].' / '.$label, 180);

                continue;
            }
            $fields[$id] = [
                'id' => $id, 'label' => $label, 'required' => $node->hasAttribute('required') || $node->getAttribute('aria-required') === 'true',
                'type' => $manual ? 'manual' : 'text', 'choices' => array_slice($choices, 0, 50),
                'key' => $manual ? null : match (strtolower(trim($label, "*: \t"))) {
                    'shop name','business name','company name' => 'name', 'city','town' => 'city',
                    'category','craft category' => 'category', 'website','portfolio' => 'portfolio',
                    'business description','artist statement','bio' => 'statement', 'price range' => 'prices',
                    'product list','products' => 'products', 'materials and process' => 'process',
                    default => null,
                },
            ];
        }
        if (! $fields) {
            return null;
        }
        $mapped = false;
        if ($ai) {
            $unknown = collect($fields)->where('type', 'text')->whereNull('key')->pluck('label', 'id')->all();
            foreach ($unknown ? app(ApplicationQuestionMapper::class)->suggest($unknown) : [] as $id => $key) {
                if (isset($unknown[$id]) && $key) {
                    $fields[$id]['key'] = $key;
                    $fields[$id]['suggested'] = $mapped = true;
                }
            }
        }

        return ['fields' => array_values($fields), 'ai' => $mapped, 'instructions' => [],
            'warning' => 'Check the original for extra steps, fees and conditional questions.'];
    }

    /** A Google Forms prefill is allowed only from a supplied /viewform?usp=pp_url&entry.N=… link.
     * No ordinary form actions, hidden inputs or third-party redirects are submitted. */
    public function prefill(string $url, array $answers): ?string
    {
        if (! preg_match('~\A(https://docs\.google\.com/forms/d/(?:e/)?[a-zA-Z0-9_-]+/viewform)\?(.+)\z~D', $url, $match)) {
            return null;
        }
        $params = [];
        foreach (explode('&', $match[2]) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            if ($key === 'usp' && $value === 'pp_url') {
                $params['usp'] = 'pp_url';
            } elseif (preg_match('/^entry\.\d+$/D', $key) && in_array($value, ['name', 'city', 'portfolio', 'statement', 'category', 'process', 'products', 'prices'], true) && filled($answers[$value] ?? null)) {
                $params[$key] = $answers[$value];
            }
        }
        $link = $match[1].'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return isset($params['usp']) && count($params) > 1 && strlen($link) <= 2000 ? $link : null;
    }

    public function merge(array $draft, array $map, array $defaults): array
    {
        $prior = array_column($draft['fields'] ?? [], null, 'id');
        $fields = array_column($map['fields'] ?? [], null, 'id');
        if (! $fields) {
            return $draft + $this->manual();
        }
        $full = $prior && (count(array_intersect_key($prior, $fields)) < max(count($fields), count($prior)) / 2
            || ($draft['manual'] ?? false) !== ($map['manual'] ?? false));
        $answers = $changed = [];
        $check = $draft['check'] ?? [];
        $booth = false;
        foreach ($fields as $id => $field) {
            $old = $prior[$id] ?? null;
            $same = $old && $this->identity($field) === $this->identity($old);
            if ($prior && ($full || ! $same)) {
                $changed[$id] = $old ? $this->describe($old) : 'New question';
                $booth = $booth || $this->booth($field) || ($old && $this->booth($old));
            }
            if ($field['type'] === 'manual') {
                continue;
            }
            $answers[$id] = $full || ! $old || ($old['type'] !== $field['type'])
                ? ($field['type'] === 'text' ? ($defaults[$field['key'] ?? ''] ?? '') : '')
                : ($draft['answers'][$id] ?? '');
        }
        $removed = array_diff_key($prior, $fields);
        foreach ($removed as $old) {
            $booth = $booth || $this->booth($old);
        }
        foreach ($fields as $id => $field) {
            if (($booth && $this->booth($field)) || isset($changed[$field['condition'] ?? ''])) {
                $changed[$id] ??= 'Related requirement changed';
            }
            if (isset($answers[$id]) && ! empty($field['choices']) && ! in_array($answers[$id], $field['choices'], true)) {
                $answers[$id] = '';
            }
        }
        if ($changed || $removed) {
            $draft['previous'] = ['fields' => array_values($prior), 'answers' => $draft['answers'] ?? []];
        }
        $draft['fields'] = array_values($fields);
        $draft['answers'] = $answers;
        $draft['check'] = $changed + array_intersect_key($check, $fields);
        $draft['full'] = $full || ($draft['full'] ?? false);
        $draft['manual'] = $map['manual'] ?? false;
        foreach (['warning', 'instructions', 'ai', 'fillable', 'fingerprint'] as $field) {
            $draft[$field] = $map[$field] ?? null;
        }

        return $draft;
    }

    private function identity(array $field): array
    {
        return array_intersect_key($field, array_flip(['label', 'type', 'choices', 'required', 'condition', 'page']));
    }

    private function describe(array $field): string
    {
        return $field['label'].(empty($field['choices']) ? '' : ' · '.implode(', ', $field['choices']));
    }

    private function booth(array $field): bool
    {
        return (bool) preg_match('/\b(booth|tent|fee|space|price|footprint|photo|size|power|electricity)\b/i', $field['label']);
    }
}
