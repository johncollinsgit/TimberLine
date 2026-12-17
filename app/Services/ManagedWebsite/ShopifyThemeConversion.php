<?php

namespace App\Services\ManagedWebsite;

use App\Models\TenantSite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Converts data only. Template files never execute and URLs are never fetched. */
class ShopifyThemeConversion
{
    public function convert(TenantSite $site, array $files, callable $read): array
    {
        $report = [
            'Shopify 2.0. Page templates become editable drafts. Store data and menus stay in Everbranch.',
            'Only supported headings, text, first buttons, packaged photos, colors and font styles transfer. Check spacing, styling and links.',
            'Liquid, CSS, scripts, app code, checkout, header and footer groups are excluded.',
        ];
        $settings = $this->styles(isset($files['config/settings_data.json']) ? $read('config/settings_data.json') : [], $files, $report);
        $pages = [];
        $existing = $site->pages()->where('tenant_id', $site->tenant_id)->get()
            ->keyBy(fn ($page) => WebsitePageAddresses::slug($site, $page));
        $paths = array_keys($files);
        sort($paths, SORT_STRING);
        foreach ($paths as $path) {
            if (! preg_match('#^templates/.*\.(json|liquid)$#iD', $path)) {
                continue;
            }
            if (! mb_check_encoding($path, 'UTF-8') || strlen($path) > 255) {
                throw ValidationException::withMessages(['theme' => 'Use UTF-8 template names up to 255 bytes.']);
            }
            if (preg_match('#^templates/(product|collection)(?:\.[^/]+)?\.json$#D', $path, $match)) {
                $template = $read($path);
                $sections = [];
                foreach ((array) ($template['sections'] ?? []) as $id => $section) {
                    $name = is_string($section['type'] ?? null) ? $section['type'] : $id;
                    $sections[] = mb_substr(strip_tags((string) $name), 0, 80);
                }
                $this->note($report, $path, 'Native '.$match[1].' layout retained. No template sections imported.'
                    .($sections ? ' Review '.implode(', ', $sections).'.' : ''));

                continue;
            }
            if (! preg_match('#^templates/(index|page(?:\.([^/]+))?)\.json$#D', $path, $match)) {
                $this->note($report, $path, 'Unsupported template. No sections imported.');

                continue;
            }
            if (count($pages) >= 50) {
                $this->note($report, $path, 'Skipped. A design holds up to 50 pages.');

                continue;
            }
            $home = $match[1] === 'index';
            $handle = Str::slug($match[2] ?? 'page');
            $title = $home ? 'Home' : mb_substr(Str::headline($handle ?: 'Page'), 0, 190);
            $blocks = $this->blocks($read($path), $path, $title, $files, $report);
            if (! $blocks) {
                $this->note($report, $path, 'No supported sections. Page left unchanged.');

                continue;
            }
            $slug = $home ? '/' : $this->pageSlug($site, $handle, $existing, $pages);
            $type = in_array($handle, ['contact', 'about', 'faq', 'services'], true) ? $handle : 'landing';
            $pages[$slug] = ['slug' => $slug, 'title' => $title, 'page_type' => $home ? 'home' : $type, 'blocks' => $blocks];
            $this->note($report, $path, count($blocks).' editable sections at /'.ltrim($slug, '/').'.');
        }
        if (! $pages) {
            $issues = array_values(array_filter($report, fn ($line) => str_starts_with($line, 'templates/')));
            throw ValidationException::withMessages(['theme' => ['No supported sections found. Use a Shopify 2.0 ZIP with templates/index.json or page JSON templates. Liquid and apps cannot be converted.', ...$issues]]);
        }
        if (! isset($pages['/'])) {
            $report[] = 'The current homepage will stay in place.';
        }

        return ['format' => 'everbranch.theme', 'version' => 1, 'name' => 'Converted Shopify design', 'source' => 'shopify-json',
            'settings' => $settings, 'pages' => array_values($pages), 'report' => $report];
    }

    private function styles(array $configuration, array $files, array &$report): array
    {
        $settings = $configuration['current'] ?? [];
        if (is_string($settings)) {
            $settings = $configuration['presets'][$settings] ?? [];
        }
        $settings = is_array($settings) ? $settings : [];
        $styles = [];
        $colors = data_get($settings, 'color_schemes.scheme-1.settings', []);
        foreach (['background' => 'surface', 'text' => 'ink', 'button' => 'brand', 'outline_button' => 'accent'] as $source => $target) {
            $value = $colors[$source] ?? $settings['colors_'.$source] ?? null;
            if (is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value)) {
                $styles['theme_palette'][$target] = $value;
            }
        }
        $font = $settings['type_body_font'] ?? null;
        if (is_string($font) && $font !== '') {
            $styles['typography'] = preg_match('/serif|garamond|georgia|baskerville|playfair|lora|merriweather/i', $font) ? 'serif' : 'sans';
            $report[] = 'The body font maps to the closest built-in style.';
        }
        if ($settings) {
            if ($logo = $this->asset($settings['logo'] ?? null, $files, 'config/settings_data.json', $report)) {
                $styles['logo_url'] = $logo;
            }
            $report[] = 'Theme settings imported '.count($styles['theme_palette'] ?? []).' colors from the primary scheme. Other theme settings are omitted.';
        }

        return $styles;
    }

    /** Keep matching editable drafts available for explicit replacement. Avoid reserved and archived paths. */
    private function pageSlug(TenantSite $site, string $handle, $existing, array $pages): string
    {
        $base = rtrim(substr($handle ?: 'page', 0, 140), '-');
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $slug = $attempt === 0 ? $base : $base.'-template-'.$attempt;
            if (isset($pages[$slug])) {
                continue;
            }
            $page = $existing->get($slug);
            if ($page && ($attempt > 0 || WebsitePageAddresses::hidden($site, $page))) {
                continue;
            }
            try {
                WebsitePageAddresses::assertFree($site, $slug, $page?->id);

                return $slug;
            } catch (ValidationException) {
                continue;
            }
        }
        throw ValidationException::withMessages(['theme' => 'Rename the page template for '.$base.' to a unique page name.']);
    }

    private function blocks(array $template, string $path, string $title, array $files, array &$report): array
    {
        $sections = $template['sections'] ?? null;
        $order = $template['order'] ?? null;
        if (! is_array($sections) || ! is_array($order) || ! array_is_list($order)) {
            $this->note($report, $path, 'Missing sections or section order.');

            return [];
        }
        $blocks = [];
        foreach ($order as $key) {
            if (! is_string($key) || ! is_array($section = $sections[$key] ?? null)) {
                $this->note($report, $path, 'An ordered section was missing or duplicated.');

                continue;
            }
            unset($sections[$key]);
            $type = is_string($section['type'] ?? null) ? $section['type'] : 'unknown';
            $native = match ($type) {
                'image-banner', 'slideshow' => 'hero',
                'image-with-text' => 'image_with_text',
                'rich-text', 'main-page', 'page' => 'text',
                'featured-collection', 'collection-list' => 'product_grid',
                'multicolumn' => 'service_cards',
                'collapsible-content' => 'faq_list',
                'contact-form' => 'contact_form',
                default => null,
            };
            if (! $native || ($section['disabled'] ?? false) || count($blocks) >= 40) {
                $reason = ($section['disabled'] ?? false) ? ' Disabled.' : (count($blocks) >= 40 ? ' Section limit reached.' : '');
                $this->note($report, $path, 'Skipped section '.mb_substr(strip_tags($type), 0, 80).'.'.$reason);

                continue;
            }
            $fields = is_array($section['settings'] ?? null) ? $section['settings'] : [];
            $children = (array) ($section['blocks'] ?? []);
            $ids = is_array($section['block_order'] ?? null) ? $section['block_order'] : array_keys($children);
            $isList = in_array($native, ['service_cards', 'faq_list'], true);
            $items = [];
            foreach ($ids as $id) {
                $child = is_string($id) || is_int($id) ? ($children[$id] ?? null) : null;
                if (! is_array($child) || ($child['disabled'] ?? false)) {
                    $this->note($report, $path, 'A disabled or missing block was skipped.');

                    continue;
                }
                unset($children[$id]);
                if (is_string($child['type'] ?? null) && str_starts_with($child['type'], 'shopify://apps/')) {
                    $this->note($report, $path, 'An app block needs a manual replacement.');

                    continue;
                }
                $values = (array) ($child['settings'] ?? []);
                if ($isList) {
                    $faq = $native === 'faq_list';
                    if (($child['type'] ?? '') !== ($faq ? 'collapsible_row' : 'column')) {
                        $this->note($report, $path, 'Unsupported block in '.$type.' omitted.');

                        continue;
                    }
                    if (count($items) >= 12) {
                        $this->note($report, $path, 'Only 12 items fit in '.$type.'. Review the remaining blocks.');
                        break;
                    }
                    $item = [];
                    foreach (['heading' => $faq ? 'heading' : 'title', 'body' => $faq ? 'row_content' : 'text'] as $field => $source) {
                        if ($text = $this->plainText($values[$source] ?? null, $type, 1000, $path, $report)) {
                            $item[$field] = $text;
                        }
                    }
                    if (! $faq && ($image = $this->asset($values['image'] ?? null, $files, $path, $report))) {
                        $item['image_url'] = $image;
                        if ($alt = $this->plainText($values['image_alt'] ?? null, $type, 1000, $path, $report)) {
                            $item['image_alt'] = $alt;
                        }
                    }
                    if (! empty($values['page']) || ! empty($values['link']) || ! empty($values['link_label'])) {
                        $this->note($report, $path, 'Linked page content and column links in '.$type.' need manual review.');
                    }
                    if (! $item || ($faq && empty($item['heading']))) {
                        $this->note($report, $path, 'Skipped an empty or untitled item in '.$type.'.');

                        continue;
                    }
                    $items[] = $item;

                    continue;
                }
                if (array_intersect_key($fields, $values)) {
                    $this->note($report, $path, 'Repeated block settings use the first value. Review '.$type.'.');
                }
                $fields += $values;
            }
            if ($children) {
                $this->note($report, $path, count($children).' unordered or disabled blocks omitted.');
            }
            $row = ['type' => $native];
            if ($isList) {
                if (! $items) {
                    $this->note($report, $path, 'No editable items in '.$type.'. Section omitted.');

                    continue;
                }
                $row['items'] = $items;
                if (! empty($fields['button_label']) || ! empty($fields['button_link']) || ! empty($fields['image'])) {
                    $this->note($report, $path, 'Section buttons or background images in '.$type.' are omitted.');
                }
                unset($fields['button_label'], $fields['image']);
            }
            foreach (['heading' => ['heading', 'title'], 'body' => ['text', 'subheading', 'description', 'content'], 'cta_label' => ['button_label', 'button_label_1']] as $field => $choices) {
                foreach ($choices as $choice) {
                    $text = $this->plainText($fields[$choice] ?? null, $type, 3000, $path, $report);
                    if ($text !== null) {
                        $row[$field] = $text;
                        break;
                    }
                }
            }
            if (in_array($type, ['main-page', 'page'], true) && empty($row['body'])) {
                $row['heading'] ??= $title;
                $this->note($report, $path, 'Add the Shopify page body in the text section. The template contains no page content.');
            }
            if ($native === 'product_grid' || ! empty($row['cta_label'])) {
                $row['cta_url'] = '/shop';
                $this->note($report, $path, 'Review buttons and collections. Links use the Everbranch shop.');
            }
            if ($image = $this->asset($fields['image'] ?? null, $files, $path, $report)) {
                $row['image_url'] = $image;
            }
            $additional = array_intersect_key($fields, array_flip(['image_2', 'mobile_image', 'video', 'video_url', 'background_image', 'button_label_2']));
            if (array_filter($additional)) {
                $this->note($report, $path, 'Replace unsupported fields in '.$type.' · '.implode(', ', array_keys(array_filter($additional))).'.');
            }
            if ($type === 'slideshow') {
                $this->note($report, $path, 'Only one slide was converted to a hero.');
            }
            $blocks[] = $row;
        }
        if ($sections) {
            $this->note($report, $path, count($sections).' sections outside the template order were omitted.');
        }

        return $blocks;
    }

    private function plainText(mixed $input, string $type, int $limit, string $path, array &$report): ?string
    {
        if (! is_string($input) || trim($input) === '') {
            return null;
        }
        $text = preg_replace('#<(?:br\s*/?|/p|/li|/div)>#i', "\n", $input);
        $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (str_contains($text, '{{') || str_contains($text, '{%')) {
            $this->note($report, $path, 'Replace dynamic content in '.$type.'.');

            return null;
        }
        if (mb_strlen($text) > $limit) {
            $this->note($report, $path, 'Long text shortened to '.number_format($limit).' characters.');
        }

        return $text !== '' ? mb_substr($text, 0, $limit) : null;
    }

    private function asset(mixed $reference, array $files, string $path, array &$report): ?string
    {
        if (! is_string($reference) || trim($reference) === '') {
            return null;
        }
        $file = basename((string) parse_url($reference, PHP_URL_PATH));
        $name = 'assets/'.$file;
        if (isset($files[$name]) && preg_match('/\.(jpe?g|webp|avif|png)$/iD', $name)) {
            return 'asset:'.$name;
        }
        $this->note($report, $path, 'Choose a replacement for '.mb_substr(strip_tags($file), 0, 80).'. The image was not packaged or uses an unsupported format.');

        return null;
    }

    private function note(array &$report, string $path, string $text): void
    {
        if (count($report) >= 2048 || mb_strlen($text) > 3000) {
            throw ValidationException::withMessages(['theme' => 'Too many conversion notes. Split this archive into smaller groups of templates.']);
        }
        $report[] = $path.' · '.$text;
    }
}
