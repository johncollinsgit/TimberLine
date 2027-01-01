<?php

namespace Tests\Support;

use App\Models\Marketplace\Operation;
use App\Services\Marketplace\CoordinatorAccess;

final class MarketplaceDirectory
{
    /** Synthetic planning data paired with public venue examples. */
    public static function seed(int $id): Operation
    {
        $shows = json_decode(file_get_contents(base_path('tests/Fixtures/Marketplace/directory-shows.json')), true, flags: JSON_THROW_ON_ERROR);
        $guides = [];
        $travel = [];
        foreach (['southeast-2026-12', 'southeast-2027-spring'] as $file) {
            $source = json_decode(file_get_contents(resource_path("data/marketplace/$file.json")), true, flags: JSON_THROW_ON_ERROR);
            foreach ($source['events'] as $event) {
                if ($event['starts_at'] < '2027-01-01') {
                    continue;
                }
                $key = explode(':', $event['source_key'])[0];
                $address = array_map('trim', explode(',', $event['address']));
                $town = preg_replace('/^Downtown /', '', $address[count($address) - 2]).', '.substr(end($address), 0, 2);
                $guides[$key] = [
                    'venueSource' => $event['source_url'], 'address' => $event['address'],
                    'point' => [$event['latitude'] ?? 34.8, $event['longitude'] ?? -82.4],
                ];
                $travel[$town] = ['miles' => 65];
            }
        }
        $guides['trfm']['name'] = 'Travelers Rest Winter Pop-Up';
        $guides['greenville-home-garden']['address'] = $shows['boutiques-bloom']['address'];
        $guides['greenville-home-garden']['point'] = $shows['boutiques-bloom']['point'];
        foreach ($shows as $key => $show) {
            $shows[$key] += ['url' => 'https://example.org/market', 'venueSource' => 'https://example.org/venue'];
            $travel[$show['place']] = ['miles' => $show['place'] === 'Banner Elk, NC' ? 143 : 42];
        }
        $travel['Greenville, SC']['center'] = [34.852, -82.399];
        $checked = '2027-01-01';

        return Operation::create([
            'uuid' => CoordinatorAccess::key('directory-catalog/'.$id),
            'kind' => 'maker_directory_catalog', 'subject_id' => $id, 'status' => 'active',
            'payload' => compact('shows', 'guides', 'travel', 'checked'),
            'result' => ['note' => 'Sample maker advice for this event.'],
        ]);
    }
}
