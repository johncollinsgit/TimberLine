<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\MarketAudience;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketSeries;
use App\Services\Marketplace\MarketWeather;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class MarketDiscussionController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private MarketSeries $series, private MarketWeather $weather) {}

    private function room(?Identity $identity, int $date, string $audience, bool $write = false): array
    {
        $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->when($write, fn ($query) => $query->lockForUpdate())->findOrFail($date);
        $organizer = $identity && MarketAudience::team($date)->where('identity_id', $identity->id)
            ->when($write, fn ($query) => $query->lockForUpdate())->first();
        $canReadPrivate = $organizer || ($identity && MarketAudience::vendorDates($identity)->where('market_id', $date)
            ->when($write, fn ($query) => $query->lockForUpdate())->first());
        $vendors = $audience === 'vendors';
        abort_if($vendors && ! $canReadPrivate, 403);
        $open = $market->ends_at->isFuture() && ! app(MarketNotices::class)->cancelled($market);
        $canSave = $organizer && $open && $this->series->canManageSeries($identity, $market);
        $kind = 'mm_room_qa_'.$audience;

        return compact('identity', 'market', 'organizer', 'vendors', 'canReadPrivate', 'audience', 'canSave', 'kind', 'open');
    }

    private function entries(array $room)
    {
        return Operation::where('subject_id', $room['market']->id)->where('kind', $room['kind'])->where('status', 'sent');
    }

    public function show(Request $request, int $marketId, string $audience)
    {
        $room = $this->room($this->access->identity($request), $marketId, $audience);
        $request->validate(['q' => 'nullable|string|max:100', 'unanswered' => 'nullable|boolean', 'page' => 'nullable|integer|min:1|max:100000']);
        $q = trim((string) $request->input('q'));
        $unanswered = $request->boolean('unanswered');
        // Search only this authorized, encrypted room. Never put answers in a public search index.
        $groups = $this->entries($room)->oldest('id')->get()->groupBy(fn ($row) => $row->payload['reply'] ?? 0);
        $questions = $groups->get(0, collect())->reverse()->filter(function ($item) use ($groups, $q, $unanswered) {
            $answers = $groups->get($item->id, collect());

            return (! $unanswered || $answers->isEmpty()) && ($q === '' || Str::contains($item->payload['body'], $q, true)
                || $answers->contains(fn ($answer) => Str::contains($answer->payload['body'], $q, true)));
        });
        $page = $request->integer('page', 1);
        $questions = (new LengthAwarePaginator($questions->forPage($page, 15), $questions->count(), 15, $page, ['path' => $request->url()]))->withQueryString();
        $policy = $this->series->settings($room['market']);
        $notice = $this->weather->latest($room['market'], $room['vendors']);

        return response()->view('marketplace.event-questions', $room + compact('questions', 'groups', 'q', 'unanswered', 'policy', 'notice'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex')->header('Referrer-Policy', 'same-origin');
    }

    public function post(Request $request, int $marketId, string $audience)
    {
        $message = DB::transaction(function () use ($request, $marketId, $audience) {
            $identity = $this->access->identity($request);
            abort_unless($identity, 403);
            $room = $this->room($identity, $marketId, $audience, true);
            $data = $request->validate([
                'action' => 'required|in:ask,reply,report,faq',
                'entry' => 'required_unless:action,ask|integer|min:1',
                'body' => ['required_if:action,ask,reply', 'string', 'max:800', 'not_regex:/[<>]/'],
                'nonce' => 'required_if:action,ask,reply|uuid',
            ]);
            $action = $data['action'];
            $target = $action === 'ask' ? null : $this->entries($room)->lockForUpdate()->findOrFail($data['entry']);
            if ($action === 'report') {
                Audit::firstOrCreate(['action' => 'market.message_reported', 'subject_id' => $target->id, 'identity_id' => $identity->id],
                    ['details' => ['market' => $marketId]]);

                return 'Reported for review.';
            }
            abort_unless($room['open'], 409);
            if ($action === 'faq') {
                $answer = $target->payload;
                abort_unless($room['canSave'] && $answer['team'] && $answer['reply'] && $answer['author'] === $identity->id, 403);
                $this->entries($room)->findOrFail($answer['reply']);
                if (! ($target->result['saved'] ?? false)) {
                    $this->series->appendFaq($identity, $room['market'], $room['vendors'], $answer['body']);
                    $target->update(['result' => ['saved' => true]]);
                }

                return 'Answer saved to the '.($room['vendors'] ? 'vendor' : 'public').' series FAQ.';
            }
            abort_if($target && $target->payload['reply'], 422);
            // Reuse event message moderation and retry protection, never the general community feed.
            $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, "market-questions/$marketId/$audience/$identity->id/".$data['nonce'])->toString();
            Operation::firstOrCreate(['uuid' => $uuid], [
                'connection_id' => 0, 'subject_id' => $marketId, 'kind' => $room['kind'], 'status' => 'sent',
                'payload' => ['name' => $room['organizer'] ? 'Organizer' : ($room['vendors'] ? 'Vendor' : 'Member'),
                    'author' => $identity->id, 'team' => $room['organizer'], 'reply' => $target?->id, 'body' => $data['body']],
            ]);

            return $target ? 'Reply posted.' : 'Question posted.';
        }, 3);

        return redirect()->route('marketplace.public.market.questions', [$marketId, $audience])->with('status', $message);
    }

    public function weather(Request $request, int $marketId)
    {
        $identity = $this->access->identity($request);
        abort_unless($identity && MarketAudience::team($marketId)->where('identity_id', $identity->id)->exists(), 403);
        $market = $this->weather->market($marketId);
        $policy = $this->series->settings($market)['weather'] ?? null;
        $preview = null;
        if ($request->isMethod('post')) {
            $data = $request->validate([
                'action' => 'required|in:preview,send', 'audience' => 'required|in:everyone,vendors',
                'body' => ['required', 'string', 'max:180', 'not_regex:/[<>]/'],
                'proof' => 'required_if:action,send|string|max:140',
            ]);
            $vendors = $data['audience'] === 'vendors';
            if ($data['action'] === 'send') {
                $this->weather->publish($market, $identity, $vendors, $data['body'], $data['proof']);

                return redirect()->route('marketplace.public.organizer.weather', $marketId)->with('status', 'Update posted. Alerts queued.');
            }
            $preview = $this->weather->preview($market, $identity, $vendors, $data['body']);
        }

        return response()->view('marketplace.event-weather', compact('market', 'policy', 'preview'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}
