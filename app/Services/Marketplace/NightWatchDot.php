<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Operation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class NightWatchDot
{
    public function advice(array $data, string $question = ''): array
    {
        $current = $data['current'];
        $queue = $data['attention'];
        $top = collect($data['areas'])->where('markets', '>', 0)->sortByDesc('saves')->first();
        $field = match (true) {
            (bool) preg_match('/cost|expense|overhead/i', $question) => 'cost_cents',
            (bool) preg_match('/gross (sales|revenue|merchandise)/i', $question) => 'gross_sales_cents',
            (bool) preg_match('/post|social|community|group|circle/i', $question) => 'posts',
            (bool) preg_match('/active (?:makers?|shops?|sellers?)|makers? (?:with sales|selling)/i', $question) => 'active_makers',
            (bool) preg_match('/active markets?|markets? with sales/i', $question) => 'active_markets',
            (bool) preg_match('/\b(ship|shipped|shipping|pick[ -]?ups?)\b/i', $question) => 'fulfillment',
            (bool) preg_match('/order|purchase|sale/i', $question) => 'orders',
            (bool) preg_match('/new maker|approval|join/i', $question) => 'makers',
            (bool) preg_match('/market|save|town|where|area/i', $question) => 'saves',
            default => 'revenue_cents',
        };
        $split = $field === 'fulfillment';
        if ($split) {
            $field = 'sales_cents';
        }
        $name = ['gross_sales_cents' => 'Gross merchandise', 'cost_cents' => 'Recorded platform costs',
            'active_makers' => 'Shops with sales', 'active_markets' => 'Markets with sales', 'sales_cents' => 'Net merchandise',
            'posts' => 'Published posts', 'orders' => 'Orders', 'makers' => 'New makers', 'saves' => 'Market saves', 'revenue_cents' => 'Platform revenue'][$field];
        $format = fn ($n) => str_ends_with($field, '_cents') ? '$'.number_format($n / 100, 2) : number_format($n);
        $delta = $current[$field] - $data['previous'][$field];
        $fact = $name.' · '.$format($current[$field]).' vs '.$format($data['previous'][$field]).' in the previous period.';
        if ($field === 'cost_cents') {
            $cost = fn ($row) => $row['missing_costs'] || $row['held'] ? 'incomplete' : $format($row['cost_cents']);
            $fact = $name.' · '.$cost($current).' vs '.$cost($data['previous']).' in the previous period. Excludes development and overhead.';
        }
        if ($split) {
            $fact = 'Pickup '.$format($current['pickup_sales_cents']).' · shipping '.$format($current['shipping_sales_cents'])
                .($current['unknown_orders'] ? ' · unclassified '.$format($current['unknown_sales_cents']) : '')
                .'. '.$fact;
        }
        if (str_ends_with($field, '_cents') && ($current['missing_fees'] || $data['previous']['missing_fees'] || $current['held'] || $data['previous']['held'])) {
            $fact .= ' Some fees are unavailable.';
        }
        $suggestion = 'Review new shops and help one maker set up pickup.';
        $target = 'makers';
        if ($queue['reports'] || $queue['orders'] || $queue['failures']) {
            $suggestion = 'Check the open cases before inviting more makers.';
            $target = 'attention';
        } elseif ($field === 'cost_cents' || $field === 'gross_sales_cents') {
            $target = 'trends';
            $suggestion = 'Compare sales, our take and our costs on the Money chart.';
        } elseif (in_array($field, ['active_makers', 'active_markets', 'sales_cents', 'orders'], true)) {
            $target = 'commerce';
            $suggestion = 'Compare the shops with sales for pickup and shipping.';
        } elseif ($top) {
            $suggestion = 'Check the next dates in '.$top['name'].' and invite a maker to offer pickup.';
            $target = 'map';
        }
        $evidence = [
            $fact,
            $queue['reports'].' reports · '.$queue['orders'].' orders to review · '.$queue['failures'].' delivery issues.',
            $queue['pending_makers'].' makers awaiting review.',
        ];
        if ($top) {
            $evidence[] = $top['name'].', '.$top['state'].' · '.$top['saves'].' saves, '.$top['makers'].' pickup makers, '.$top['markets'].' upcoming dates.';
        }

        return ['fact' => $fact, 'recommendation' => $suggestion, 'target' => $target, 'evidence' => $evidence, 'metric' => $field,
            'from' => $data['from'], 'to' => $data['to'], 'as_of' => $data['generated_at'], 'change' => $delta];
    }

    /** At most one fresh recommendation per changed 30-day picture. No member content. */
    public function watch(): void
    {
        if (! config('marketplace_watch.ai') || ! app(NightWatchAlerts::class)->recipient()) {
            return;
        }
        $data = app(NightWatchMetrics::class)->snapshot(30);
        $stamp = $this->stamp($data);
        if (Cache::get('mm:watch:last-observation') === $stamp) {
            return;
        }
        $answer = $this->ask($data, 'priorities');
        Cache::put('mm:watch:last-observation', $stamp, 6900);
        if ($answer['mode'] === 'AI suggestion') {
            Cache::put('mm:watch:advice:'.$stamp, $answer['recommendation'], 7200);
        }
    }

    private function stamp(array $data): string
    {
        return hash('sha256', json_encode([$data['days'], $data['current'], $data['previous'],
            array_intersect_key($data['attention'], array_flip(['orders', 'reports', 'failures', 'organizers', 'pending_makers']))]));
    }

    public function overview(array $data): array
    {
        $local = $this->advice($data);
        $recommendation = config('marketplace_watch.ai') ? Cache::get('mm:watch:advice:'.$this->stamp($data)) : null;

        return $recommendation ? array_replace($local, ['mode' => 'AI suggestion', 'recommendation' => $recommendation]) : $local;
    }

    /** Inference is advisory. Only numeric aggregates and a fixed topic can leave this host. */
    public function ask(array $data, string $question): array
    {
        $reply = $this->advice($data, $question);
        $account = config('bud.public_generation.account_id');
        $token = config('bud.public_generation.token');
        if (! config('marketplace_watch.ai') || ! config('bud.public_generation.enabled')
            || ! preg_match('/^[a-f0-9]{32}$/iD', (string) $account) || blank($token)) {
            return $reply + ['mode' => 'Local analysis'];
        }
        $topic = match (true) {
            (bool) preg_match('/priorit|risk|problem|issue|attention|review/i', $question) => 'priorities',
            (bool) preg_match('/invite|town|area|where|pickup/i', $question) => 'pickup recruitment',
            default => 'growth',
        };
        $facts = ['days' => $data['days'], 'topic' => $topic, 'metric' => $reply['metric'],
            'current' => $data['current'], 'previous' => $data['previous'], 'queues' => $data['attention']];
        $key = 'watch:analysis:'.hash('sha256', json_encode($facts));
        if ($cached = Cache::get($key)) {
            return array_replace($reply, ['mode' => 'AI suggestion', 'recommendation' => $cached]);
        }
        $counter = 'watch:ai:'.now(config('marketplace.timezone'))->toDateString();
        $limit = max(0, min(50, (int) config('marketplace_watch.limit')));
        if (! $limit || ! Cache::add($key.':lock', true, 20)) {
            return $reply + ['mode' => 'Local analysis'];
        }
        Cache::add($counter, 0, 90000);
        if (Cache::increment($counter) > $limit) {
            return $reply + ['mode' => 'Daily AI limit · Local analysis'];
        }
        try {
            $result = Http::withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(9)
                ->post("https://api.cloudflare.com/client/v4/accounts/{$account}/ai/v1/chat/completions", [
                    'model' => '@cf/openai/gpt-oss-20b', 'max_tokens' => 550, 'reasoning_effort' => 'low',
                    'messages' => [
                        ['role' => 'system', 'content' => 'You are Dot, advising the owner of a small maker marketplace. Recommend one specific next step for the requested topic using only these aggregates. Do not assert causes, outcomes or actions taken. Reply with a single plain English sentence under 180 characters. No links or figures. Use a suggestion, not an instruction to change payments, account access or moderation.'],
                        ['role' => 'user', 'content' => json_encode($facts, JSON_THROW_ON_ERROR)],
                    ],
                ]);
            $text = $result->json('choices.0.message.content');
            if ($result->successful() && is_string($text) && filled($text) && mb_strlen($text) <= 240
                && ! preg_match('/[<>0-9]|https?:|www\./iu', $text)) {
                Cache::put($key, trim($text), 3600);

                return array_replace($reply, ['mode' => 'AI suggestion', 'recommendation' => trim($text)]);
            }
        } catch (ConnectionException) {
            // Return verified local figures even if the provider is unavailable.
        }

        Cache::add($counter.':failed', 0, 90000);
        Cache::increment($counter.':failed');

        return $reply + ['mode' => 'AI unavailable · Local analysis'];
    }

    /** M&M never gives the model authority to send messages or choose recipients. */
    public function proposal(int $owner, Maker $maker, string $town, ?string $text): array
    {
        abort_unless($maker->status === 'approved', 409);
        $body = $text ?: 'Hi '.$maker->name.'! Would you be interested in offering market pickup in '.$town.'? Shoppers can order ahead and meet you at your booth. '.route('marketplace.public.invite');
        $proposal = ['maker' => $maker->id, 'name' => $maker->name, 'town' => $town, 'body' => $body, 'owner' => $owner];
        $nonce = (string) Str::uuid();
        Cache::put('mm:watch:draft:'.$owner, ['token' => $nonce, 'content' => $proposal], 600);

        return $proposal + ['token' => $nonce];
    }

    public function approve(int $owner, Maker $maker, string $town, string $text, string $token): void
    {
        $key = 'mm:watch:draft:'.$owner;
        $current = Cache::get($key);
        abort_unless(($current['token'] ?? null) === $token, 409);
        $draft = $current['content'];
        abort_unless($maker->status === 'approved' && $draft === [
            'maker' => $maker->id, 'name' => $maker->name, 'town' => $town, 'body' => $text, 'owner' => $owner,
        ], 409, 'Review the latest invitation before approving.');
        Operation::firstOrCreate(['uuid' => $token, 'kind' => 'mm_watch_invitation'], [
            'actor_user_id' => $owner, 'subject_id' => $maker->id, 'status' => 'approved_draft', 'payload' => $draft,
        ]);
        Cache::forget($key);
    }
}
