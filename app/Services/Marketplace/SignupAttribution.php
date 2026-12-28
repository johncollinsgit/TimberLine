<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Market;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Anonymous signup cohorts. No member, link ID, email, invitation token or free text goes in the report data. */
final class SignupAttribution
{
    public const ACTION = 'signup.source';

    public const ANSWERS = ['market', 'maker', 'friend', 'facebook', 'instagram', 'google', 'other', 'skip'];

    public const PROMPT = 'mm_signup_prompt';

    public const LANDING = 'mm_signup_landing';

    private const ROLES = ['customer' => 'shopper', 'maker' => 'maker', 'market' => 'organizer'];

    private const CHANNELS = ['market', 'maker', 'friend', 'facebook', 'instagram', 'google', 'email'];

    private const LINKS = ['maker_invite', 'organizer_invite', 'market_qr', ...self::CHANNELS, 'unknown'];

    private function allowed(Request $request): bool
    {
        return config('marketplace_watch.measure') && $request->hasSession()
            && $request->header('DNT') !== '1' && $request->header('Sec-GPC') !== '1'
            && ! $request->hasAny(['preview', 'test', 'fixture']) && ! $request->attributes->has('studio_maker');
    }

    /** First recognized guest arrival only. Untrusted query values never pass through to the session. */
    public function observe(Request $request, Response $response): void
    {
        if (! $this->allowed($request)) {
            $request->session()->forget([self::PROMPT, self::LANDING]);

            return;
        }
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || $request->session()->has('marketplace_identity') || $request->session()->get(self::LANDING.'.expires', 0) > now()->timestamp
            || $request->routeIs('marketplace.public.studio.*', 'marketplace.public.account.verify')
            || str_contains(strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '')), 'prefetch')) {
            return;
        }
        $link = $this->channel($request);
        if ($link !== null) {
            $request->session()->put(self::LANDING, ['link' => $link, 'expires' => now()->addDay()->timestamp]);
        }
    }

    private function channel(Request $request): ?string
    {
        $query = $request->query();
        $via = $query['via'] ?? null;
        if ($request->routeIs('marketplace.public.join', 'marketplace.public.join.path')) {
            $role = $request->route('path') ?? ($query['role'] ?? null);
            if ($role === 'maker' && $via === 'invite') {
                $id = $query['event'] ?? null;
                if (is_string($id) && preg_match('/^[1-9][0-9]{0,17}$/D', $id)
                    && Market::whereKey($id)->where('status', 'published')->whereNull('superseded_by_market_id')
                        ->where('ends_at', '>=', now())->exists()) {
                    return 'market_qr';
                }

                return 'maker_invite';
            }
            if (in_array($role, ['organizer', 'market'], true) && in_array($via, ['invite', 'organizer_invite'], true)
                && ! $request->hasAny(['claim_market', 'action'])) {
                return 'organizer_invite';
            }
        }
        foreach (['utm_source', 'source'] as $key) {
            if (is_string($query[$key] ?? null) && in_array($channel = strtolower($query[$key]), self::CHANNELS, true)) {
                return $channel;
            }
        }

        return null;
    }

    /** A 15-minute handoff covers verification in another browser without putting analytics in a magic URL. */
    public function issued(Request $request, LoginLink $link, string $role): void
    {
        if (! $this->allowed($request) || $request->input('entry') === 'signin' || $request->session()->has('marketplace_identity')) {
            return;
        }
        $landing = $request->session()->get(self::LANDING);
        $source = ($landing['expires'] ?? 0) > now()->timestamp ? $landing['link'] : 'unknown';
        Cache::put('mm:signup:'.$link->id, ['role' => self::ROLES[$role], 'link' => $source], $link->expires_at);
    }

    /** Called only after link consumption, account creation, and successful sign-in, never on returning logins. */
    public function verified(Request $request, Identity $identity, LoginLink $link): void
    {
        if (! $this->allowed($request) || ! $identity->wasRecentlyCreated || ! $identity->active || $request->session()->get('marketplace_identity') !== $identity->id) {
            return;
        }
        $context = Cache::pull('mm:signup:'.$link->id);
        if (! in_array($context['role'] ?? null, self::ROLES, true)
            || ! in_array($context['link'] ?? null, self::LINKS, true)) {
            return;
        }
        $record = Audit::create(['action' => self::ACTION, 'details' => ['role' => $context['role'], 'link' => $context['link']]]);
        $request->session()->put(self::PROMPT, ['id' => $identity->id, 'record' => $record->id, 'expires' => now()->addDay()->timestamp]);
    }

    private function eligible(Request $request): ?int
    {
        if (! $this->allowed($request) || $request->session()->hasAny(['marketplace_challenge', 'marketplace_password_setup'])) {
            return null;
        }
        $prompt = $request->session()->get(self::PROMPT);
        if (($prompt['expires'] ?? 0) <= now()->timestamp || $prompt['id'] !== app(MarketplaceAccess::class)->identity($request)?->id) {
            return null;
        }

        return $prompt['record'];
    }

    public function shouldAsk(Request $request): bool
    {
        return $request->isMethod('GET') && $request->routeIs('marketplace.public.home', 'marketplace.public.stories',
            'marketplace.public.maker.dashboard', 'marketplace.public.organizer.dashboard', 'marketplace.public.community.index',
            'marketplace.public.account', 'marketplace.public.social.hub')
            && $request->query() === []
            && rescue(fn () => ($id = $this->eligible($request))
                && Audit::whereKey($id)->where('action', self::ACTION)->whereNull('details->answer')->exists(), false);
    }

    /** First answer wins, even across two tabs. A skip dismisses the prompt without changing the observed channel. */
    public function answer(Request $request, string $answer): void
    {
        $id = $this->eligible($request);
        abort_unless($id, 403);
        abort_unless(in_array($answer, self::ANSWERS, true), 422);
        DB::transaction(function () use ($id, $answer) {
            $record = Audit::whereKey($id)->where('action', self::ACTION)->lockForUpdate()->firstOrFail();
            if (! isset($record->details['answer'])) {
                $record->update(['details' => [...$record->details, 'answer' => $answer]]);
            }
        }, 3);
        $request->session()->forget(self::PROMPT);
    }

    private function emptyCounts(): array
    {
        return ['total' => 0, 'answered' => 0, 'skipped' => 0, 'pending' => 0,
            'roles' => array_fill_keys(array_values(self::ROLES), 0),
            'answers' => array_fill_keys(self::ANSWERS, 0),
            'links' => array_fill_keys(self::LINKS, 0)];
    }

    /** Return only grouped counts and fixed categories. The answer is attributed to the signup date. */
    public function report(int $days, ?CarbonImmutable $asOf = null): array
    {
        $window = new NightWatchWindow(in_array($days, [1, 7, 30, 90], true) ? $days : 7, $asOf ?? CarbonImmutable::now());
        $totals = $this->emptyCounts();
        $roles = array_fill_keys(array_values(self::ROLES), $totals);
        $rows = DB::table('marketplace_audits')->where('action', self::ACTION)
            ->whereBetween('created_at', [$window->from->utc(), $window->to->utc()])
            ->select(['details->role as signup_role', 'details->link as link_code', 'details->answer as answer_code'])
            ->selectRaw('case when updated_at > ? then 0 else 1 end as current_answer, count(*) as signups', [$window->to->utc()])
            ->groupBy('signup_role', 'link_code', 'answer_code', 'current_answer')->cursor();
        foreach ($rows as $row) {
            $role = $row->signup_role;
            if (! isset($roles[$role])) {
                continue;
            }
            $link = isset($totals['links'][$row->link_code]) ? $row->link_code : 'unknown';
            $answer = $row->current_answer && isset($totals['answers'][$row->answer_code]) ? $row->answer_code : null;
            $count = (int) $row->signups;
            $this->add($totals, $role, $link, $answer, $count);
            $this->add($roles[$role], $role, $link, $answer, $count);
        }

        return $totals + ['by_role' => $roles];
    }

    private function add(array &$counts, string $role, string $link, ?string $answer, int $count): void
    {
        $counts['total'] += $count;
        $counts['roles'][$role] += $count;
        $counts['links'][$link] += $count;
        if ($answer === null) {
            $counts['pending'] += $count;

            return;
        }
        $counts['answers'][$answer] += $count;
        $counts[$answer === 'skip' ? 'skipped' : 'answered'] += $count;
    }
}
