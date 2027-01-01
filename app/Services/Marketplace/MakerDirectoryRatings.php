<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Collection;

final class MakerDirectoryRatings
{
    private const KIND = 'maker_directory_rating';

    public const GROSS = [
        'under250' => 'Under $250', '250' => '$250–499', '500' => '$500–749', '750' => '$750–999',
        '1000' => '$1,000–1,249', '1250' => '$1,250–1,499', '1500' => '$1,500–1,999',
        '2000' => '$2,000–2,499', '2500' => '$2,500–2,999', '3000' => '$3,000–3,499',
        '3500' => '$3,500–3,999', '4000' => '$4,000–4,999', '5000' => '$5,000–5,999',
        '6000' => '$6,000–7,499', '7500' => '$7,500–9,999', '10000' => '$10,000–14,999', '15000' => '$15,000+',
    ];

    public function __construct(private MakerCommunity $community) {}

    /** Called with the shop locked. One editable report per shop and show, across repeat dates. */
    public function save(Maker $shop, Identity $member, string $show, ?int $score, ?string $gross): void
    {
        $key = ['kind' => self::KIND, 'subject_id' => $shop->id,
            'uuid' => CoordinatorAccess::key('directory-rating/'.$shop->id.'/'.$show)];
        if ($score === null && $gross === null) {
            Operation::where($key)->delete();

            return;
        }
        Operation::updateOrCreate($key, ['status' => 'active', 'payload' => [
            'author' => $member->id, 'show' => $show, 'score' => $score, 'gross' => $gross,
        ]]);
    }

    public function summaries(Identity $viewer, Maker $shop, Collection $shows): array
    {
        $rows = Operation::query()->from('marketplace_operations as r')
            ->join('marketplace_makers as shop', 'shop.id', '=', 'r.subject_id')
            ->join('marketplace_memberships as member', 'member.maker_id', '=', 'r.subject_id')
            ->join('marketplace_identities as author', 'author.id', '=', 'member.identity_id')
            ->where('r.kind', self::KIND)->where('r.status', 'active')->where('shop.status', 'approved')
            ->where('author.active', true)->where('member.active', true)->where('member.role', 'owner')
            ->whereNotIn('r.subject_id', $this->community->blockedShops($viewer))
            ->select(['r.id', 'r.subject_id', 'r.payload', 'member.identity_id'])->cursor();
        $reports = [];
        foreach ($rows as $row) {
            $data = $row->payload;
            $show = $data['show'];
            if ($data['author'] !== (int) $row->identity_id || ! $shows->has($show)) {
                continue;
            }
            $reports[$show][$row->subject_id] = $data;
        }

        $result = [];
        foreach ($reports as $show => $group) {
            $scores = collect($group)->pluck('score')->filter(fn ($score) => $score !== null);
            $bands = array_values(array_filter(array_column($group, 'gross')));
            $shared = count($bands);
            $result[$show] = [
                'average' => $scores->isEmpty() ? null : round($scores->avg(), 1),
                'count' => $scores->count(), 'mine' => $group[$shop->id]['score'] ?? null,
                'band' => $group[$shop->id]['gross'] ?? null,
                'gross' => $shared >= 3 ? $this->range($bands) : null,
            ];
        }

        return $result;
    }

    private function range(array $bands): string
    {
        // Retain duplicate votes. Trim complete outer quarters only as participation grows.
        $ranks = array_flip(array_keys(self::GROSS));
        usort($bands, fn ($a, $b) => $ranks[$a] <=> $ranks[$b]);
        $trim = intdiv(count($bands), 4);
        $bottom = $bands[$trim];
        $top = $bands[count($bands) - 1 - $trim];
        $first = self::GROSS[$bottom];
        if ($bottom === $top) {
            return $first;
        }
        $low = $bottom === 'under250' ? '$0' : explode('–', $first)[0];
        $high = (string) $top === '15000' ? '$15,000+' : '$'.explode('–', self::GROSS[$top])[1];

        return $low.'–'.$high;
    }
}
