<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\CommunityPhoto;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Services\Marketplace\CommunityAuthors;
use App\Services\Marketplace\CommunityPhotography;
use App\Services\Marketplace\CommunityPhotos;
use App\Services\Marketplace\CommunityReports;
use App\Services\Marketplace\MakerUpdates;
use App\Services\Marketplace\MarketCovers;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceFeed;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\MemberSession;
use App\Services\Marketplace\ProfileBusinessPosts;
use App\Services\Marketplace\ShopperShowcase;
use App\Services\Marketplace\StudioStories;
use App\Services\Marketplace\TopComment;
use App\Services\Marketplace\VideoComments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommunityController extends Controller
{
    private const COMMENTS_PER_PAGE = 20;

    private const CONTRIBUTIONS_PER_PAGE = 15;

    public function __construct(private MarketplaceAccess $access, private CommunityAuthors $authors, private StudioStories $stories) {}

    public function index(Request $request, CommunityPhotography $photography)
    {
        $viewer = $this->access->identity($request);
        $filters = $request->validate(['maker' => 'nullable|string|max:160', 'market' => 'nullable|string|max:160']);
        $maker = empty($filters['maker']) ? null : Maker::where('status', 'approved')->where('slug', $filters['maker'])->firstOrFail();
        $market = empty($filters['market']) ? null : Market::where('status', 'published')->where('slug', $filters['market'])->firstOrFail();
        $posts = CommunityEntry::forFeed($viewer)->whereNull('parent_id')
            ->when($maker, fn ($q) => $q->where('maker_id', $maker->id))
            ->when($market, fn ($q) => $q->where('market_id', $market->id))
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(12)->withQueryString();

        $cover = $photography->maker($maker);
        if ($market) {
            $eventPhoto = app(MarketCovers::class)->display($market, 'hero');
            if ($eventPhoto['scope'] !== 'artwork') {
                $cover = [...$eventPhoto, 'url' => $eventPhoto['source'] ?? route('marketplace.public.markets.show', $market->slug)];
            }
        }
        if (! $cover) {
            $featured = CommunityEntry::featured()->forParticipant($viewer)->whereNotIn('id', DB::table('marketplace_circle_posts')->select('entry_id'))
                ->whereNull('parent_id')->when($maker, fn ($q) => $q->where('maker_id', $maker->id))
                ->when($market, fn ($q) => $q->where('market_id', $market->id))->latest('published_at')->first();
            $cover = $featured ? ['src' => route('marketplace.public.community.featured.photo', $featured->id), 'alt' => $featured->photo->alt,
                'credit' => $featured->public_name, 'url' => route('marketplace.public.community.permalink', $featured->id)] : $photography->craft('art-prints');
        }
        $discovery = ! $maker && ! $market && $posts->isEmpty() ? $photography->discover() : collect();

        return view('marketplace.community.feed', [...compact('viewer', 'posts', 'maker', 'market', 'cover', 'discovery'), 'authors' => $viewer ? $this->authors->postChoices($viewer) : collect()]);
    }

    public function show(Request $request, int $entry, MarketplaceFeed $feed)
    {
        $viewer = $this->access->identity($request);
        $post = CommunityEntry::forFeed($viewer)->whereNull('parent_id')->find($entry);
        $position = $feed->returnPosition($request->query());
        if (! $post) {
            abort_if($request->expectsJson(), 404);

            return $this->unavailable($viewer, $position);
        }
        $replies = CommunityEntry::forFeed($viewer)->where('parent_id', $post->id)->orderBy('published_at')->orderBy('id')
            ->paginate(self::COMMENTS_PER_PAGE)->appends($position);

        $top = TopComment::thread($post->id, $viewer);

        $respond = $viewer ? $request->old('reply_to_id', $request->query('respond')) : null;
        $question = $respond && is_scalar($respond) ? CommunityEntry::visible()->forParticipant($viewer)
            ->where('parent_id', $post->id)->whereNull('reply_to_id')->find((int) $respond) : null;

        return view('marketplace.community.thread', [...compact('viewer', 'post', 'replies', 'top', 'position', 'question'), 'authors' => $viewer ? $this->authors->choices($viewer) : collect()]);
    }

    public function permalink(Request $request, int $entry, MarketplaceFeed $feed)
    {
        $viewer = $this->access->identity($request);
        if (! $request->wantsJson()) {
            $item = CommunityEntry::visible()->forParticipant($viewer)->find($entry);

            return $item ? $this->returnToEntry($item, $viewer) : $this->unavailable($viewer, $feed->returnPosition($request->query()));
        }

        // The viewer shares a post's visibility, reactions and moderated discussion.
        // A picture attached to a reply keeps its own likes within its parent's thread.
        $photo = CommunityEntry::forFeed($viewer)->whereHas('photo')->findOrFail($entry);
        $thread = $photo->parent_id ?? $photo->id;
        $caption = $photo->body;
        if (isset($photo->story_context['event'])) {
            $caption = $this->stories->storyNotice($photo, $this->stories->links($photo))['caption'] ?? $caption;
        }
        $top = TopComment::thread($thread, $viewer);
        $comments = CommunityEntry::forFeed($viewer)->where('parent_id', $thread)
            ->orderBy('published_at')->orderBy('id')->paginate(self::COMMENTS_PER_PAGE);

        return response()->json([
            'author' => $photo->public_name, 'authorUrl' => $photo->authorUrl(), 'caption' => $caption, 'date' => $photo->published_at?->toDateString(),
            'likes' => $photo->likes_count, 'liked' => (bool) $photo->viewer_likes,
            'like' => $viewer && (! $photo->parent_id || $photo->identity_id !== $viewer->id || $photo->viewer_likes)
                ? route('marketplace.public.community.like', $photo->id) : null,
            'top' => $top, 'entry' => $photo->id,
            'reply' => $viewer ? route('marketplace.public.community.reply', $thread) : null,
            'thread' => route('marketplace.public.community.show', $thread).'#comments',
            'total' => $comments->total(), 'next' => $comments->nextPageUrl(),
            'comments' => $comments->getCollection()->map(fn (CommunityEntry $reply) => [
                'id' => $reply->id, 'likes' => $reply->likes_count, 'liked' => (bool) $reply->viewer_likes,
                'like' => $viewer && ($viewer->id !== $reply->identity_id || $reply->viewer_likes)
                    ? route('marketplace.public.community.like', $reply->id) : null,
                'answerTo' => $reply->question?->public_name,
                'name' => $reply->public_name, 'authorUrl' => $reply->authorUrl(), 'text' => $reply->body ?: $reply->photo?->alt,
                'url' => route('marketplace.public.community.permalink', $reply->id),
            ]),
        ])->header('Cache-Control', 'private, no-store')->header('Vary', 'Accept');
    }

    private function unavailable(?Identity $identity, array $position)
    {
        return response()->view('marketplace.community.unavailable', compact('identity', 'position'), 404)
            ->header('Cache-Control', 'private, no-store');
    }

    private function returnToEntry(CommunityEntry $item, ?Identity $viewer)
    {
        if (! $item->parent_id) {
            return redirect()->route('marketplace.public.community.show', $item->id);
        }
        $earlier = CommunityEntry::visible()->forParticipant($viewer)->where('parent_id', $item->parent_id)
            ->where(fn ($q) => $q->where('published_at', '<', $item->published_at)
                ->orWhere(fn ($sameTime) => $sameTime->where('published_at', $item->published_at)->where('id', '<', $item->id)))->count();

        return redirect()->route('marketplace.public.community.show', ['entry' => $item->parent_id, 'page' => 1 + intdiv($earlier, self::COMMENTS_PER_PAGE)])
            ->withFragment('community-'.$item->id);
    }

    public function openNotice(Request $request, MarketplaceNotifications $notifications, string $key)
    {
        $viewer = $this->access->identity($request) ?? abort(403);
        $page = $request->validate(['page' => 'nullable|integer|min:1|max:10000'])['page'] ?? 1;
        $query = $notifications->inbox($viewer)->where('event_key', $key);
        $entry = $notifications->storyDiscussions($viewer, (clone $query)->get())->get($key);
        if (! $entry) {
            return redirect()->route('marketplace.public.account.notifications', [], 303)
                ->with('status', 'This discussion is no longer available.');
        }

        if ($entry->status === 'published') {
            $target = $this->returnToEntry($entry, $viewer);
        } else {
            $newer = CommunityEntry::where('identity_id', $viewer->id)->where('id', '>', $entry->id)->count();
            $target = redirect()->route('marketplace.public.community.mine', ['page' => 1 + intdiv($newer, self::CONTRIBUTIONS_PER_PAGE)])
                ->withFragment('contribution-'.$entry->id);
        }
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return $target->setStatusCode(303)->with('opened_story_notice', [
            'viewer' => $viewer->id, 'entry' => $entry->id, 'page' => (int) $page, 'key' => $key,
        ]);
    }

    public function mine(Request $request)
    {
        $viewer = $this->access->identity($request);
        if (! $viewer) {
            return MemberSession::orderSignIn('posts');
        }
        $entries = CommunityEntry::where('identity_id', $viewer->id)->with('photo')->latest('id')->paginate(self::CONTRIBUTIONS_PER_PAGE);

        $actors = $this->authors->choices($viewer);

        $published = $entries->getCollection()->where('status', 'published');
        $videoIds = $published->whereNotNull('video_id')->modelKeys();
        $discussions = $videoIds ? VideoComments::visible()->forParticipant($viewer)->whereKey($videoIds)->with('video')->get()
            ->filter(fn ($entry) => $entry->video->isPlayable())->keyBy('id') : collect();
        $postIds = $published->whereNull('video_id')->modelKeys();
        $comments = $entries->getCollection()->whereNull('video_id')->where('status', 'pending')->whereNotNull('parent_id');
        $postIds = array_merge($postIds, $comments->pluck('parent_id')->all());
        $posts = $postIds ? CommunityEntry::visible()->forParticipant($viewer)->whereKey($postIds)->pluck('id')->flip() : collect();

        $publicProfile = ShopperShowcase::enabled() ? DB::table('marketplace_social_people')->where('identity_id', $viewer->id)
            ->where('discoverable', true)->first(['showcase', 'spotlight_id', 'profile_revision']) : null;
        $roles = $publicProfile ? ProfileBusinessPosts::visibleRoles($viewer->id, $publicProfile) : collect();
        $linkedShops = $roles->pluck('maker_id')->filter();
        $personal = $publicProfile ? ShopperShowcase::shareable($viewer->id, $roles)
            ->whereKey($postIds)->pluck('id')->flip() : collect();
        $profilePosts = $publicProfile ? ShopperShowcase::postIds($publicProfile) : [];

        return view('marketplace.community.mine', compact('personal', 'publicProfile', 'profilePosts', 'linkedShops', 'viewer', 'entries', 'actors', 'discussions', 'posts'));
    }

    public function makerUpdate(Request $request, int $id, MakerUpdates $updates)
    {
        $viewer = $this->access->identity($request);
        if (! $viewer) {
            abort_if($request->expectsJson(), 403);

            return MemberSession::orderSignIn('posts');
        }
        $maker = $this->access->maker($request, $id);
        abort_unless($maker->status === 'approved', 403);
        abort_unless($this->authors->choices($viewer)->has('maker:'.$id), 403);

        $revision = $this->stories->editor($request, $viewer, 'maker', $id);
        $selectedVideo = old('video_ref', $revision?->story_context['video_ref'] ?? null);

        return view('marketplace.maker-update', [
            'revision' => $revision,
            'canShareShop' => ! $revision && ProfileBusinessPosts::shops($viewer->id)->containsStrict($maker->id),
            'maker' => $maker, 'viewer' => $viewer, 'studio' => MakerVideo::invited($id), 'products' => $this->stories->products($maker),
            'videos' => $request->filled('neighbor') ? collect() : $this->stories->videos($maker, is_string($selectedVideo) ? $selectedVideo : null),
            ...$updates->context($request, $maker),
        ]);
    }

    public function storeMakerUpdate(Request $request, int $id, MakerUpdates $updates, CommunityPhotos $photos)
    {
        $maker = $this->access->maker($request, $id);
        abort_unless($maker->status === 'approved', 403);
        $context = $updates->context($request, $maker);
        // A workspace update is always a public submission as this shop, never a circle post.
        $request->merge(['actor' => 'maker:'.$id, 'circle_id' => null, 'recommended_maker_id' => null, 'feature_consent' => false]);
        if ($request->has('story_format')) {
            $story = $this->stories->makerStory($request, $maker);
            $item = $this->submit($request, $photos, null, story: $story);

            return $this->receipt($item);
        }
        $request->validate(['video_ref' => 'prohibited']);
        $this->submit($request, $photos, null, $context['footer']);

        return redirect()->route('marketplace.public.maker.dashboard', $id)->with('status', 'Update submitted for review.');
    }

    public function organizerStory(Request $request, int $id)
    {
        $viewer = $this->access->identity($request);
        if (! $viewer) {
            abort_if($request->expectsJson(), 403);

            return MemberSession::orderSignIn('posts');
        }
        $event = $this->stories->organizer($viewer, $id);

        return view('marketplace.community.organizer-story', [
            'revision' => $this->stories->editor($request, $viewer, 'market', $id),
            'viewer' => $viewer, 'event' => $event,
            'vendors' => $this->stories->vendors($event),
            'introduction' => $request->has('introduce') ? $request->integer('introduce') : null,
        ]);
    }

    public function storeOrganizerStory(Request $request, int $id, CommunityPhotos $photos)
    {
        $viewer = $this->access->identity($request);
        abort_unless($viewer, 403);
        $event = $this->stories->organizer($viewer, $id);
        $story = $this->stories->marketStory($request, $event);
        $request->merge(['actor' => 'market:'.$event->id, 'circle_id' => null, 'recommended_maker_id' => null, 'feature_consent' => false]);

        return $this->receipt($this->submit($request, $photos, null, story: $story));
    }

    private function receipt(CommunityEntry $item)
    {
        return redirect()->route('marketplace.public.community.mine')
            ->with('story_receipt', $item->id)->with('story_key', $item->request_key);
    }

    public function store(Request $request, CommunityPhotos $photos, ?int $entry = null)
    {
        $item = $this->submit($request, $photos, $entry);

        if ($request->has('profile_owner')) {
            return redirect()->route('marketplace.public.social.profile', ['person', $item->identity_id])
                ->withFragment('posts')->with('profile_submitted', $item->id);
        }

        if ($entry !== null && $request->wantsJson()) {
            return response()->json(['status' => 'Submitted for review.'], 202);
        }

        return redirect()->route('marketplace.public.community.mine')->with('status', 'Submitted for review.');
    }

    private function submit(Request $request, CommunityPhotos $photos, ?int $entry, ?string $footer = null, ?array $story = null): CommunityEntry
    {
        $viewer = $this->access->identity($request);
        abort_unless($viewer, 403);
        $editing = $request->filled('edit_entry');
        abort_if($editing && ! $story, 422);
        $data = $request->validate([
            'reply_to_id' => $entry === null ? 'prohibited' : 'nullable|integer|min:1',
            'edit_entry' => 'sometimes|required|integer|min:1',
            'story_version' => $editing ? 'required|integer|min:0|max:2147483646' : 'prohibited',
            'profile_owner' => 'sometimes|required|integer|min:1',
            'show_on_profile' => 'sometimes|boolean',
            'share_shop' => $entry !== null || $editing ? 'prohibited' : 'sometimes|required|integer|min:1',
            'circle_id' => 'nullable|integer|min:1', 'recommended_maker_id' => 'nullable|integer|min:1',
            'request_key' => 'required|uuid', 'actor' => 'required|string|max:40',
            'public_name' => 'nullable|string|max:100', 'body' => ($story['format'] ?? null) === 'journal' ? 'required|string|max:12000' : ($editing ? 'nullable|string|max:3000' : 'nullable|required_without:photo|string|max:3000'),
            'photo' => $editing ? 'prohibited' : 'nullable|required_if:photo_expected,1|file|mimes:jpeg,jpg,png,webp|max:4096|dimensions:max_width=6000,max_height=6000',
            'alt' => 'nullable|required_with:photo|string|max:200', 'feature_consent' => 'sometimes|boolean',
        ], ['photo.required_if' => 'Reattach your photo or choose Skip photo.']);
        if ($footer) {
            $data['body'] = trim(($data['body'] ?? '')."\n\n".$footer);
            if (mb_strlen($data['body']) > 3000) {
                throw ValidationException::withMessages(['body' => 'Shorten your update to leave room for the link.']);
            }
        }
        $jpeg = $request->hasFile('photo') ? $photos->jpeg($request->file('photo')) : null;

        return DB::transaction(function () use ($viewer, $entry, $data, $jpeg, $request, $story): CommunityEntry {
            $identity = Identity::where('active', true)->lockForUpdate()->findOrFail($viewer->id);
            $actor = $this->authors->choices($identity)->get($data['actor']);
            abort_unless($actor, 403);
            if (isset($data['share_shop'])) {
                abort_unless(ShopperShowcase::enabled() && empty($data['circle_id']) && $actor['kind'] === 'maker'
                    && (int) $data['share_shop'] === $actor['maker_id'], 422);
            }
            if (isset($data['profile_owner'])) {
                abort_unless((int) $data['profile_owner'] === (int) $identity->id && $actor['kind'] === 'customer'
                    && $entry === null && ! $story && empty($data['circle_id']) && ShopperShowcase::enabled(), 403);
                $name = DB::table('marketplace_social_people')->where('identity_id', $identity->id)
                    ->where('discoverable', true)->lockForUpdate()->value('public_name');
                if (! $name || $name !== ($data['public_name'] ?? null)) {
                    throw ValidationException::withMessages(['public_name' => 'Your public profile changed. Check your name before posting.']);
                }
                $data['show_on_profile'] = true;
            }
            if (isset($data['edit_entry'])) {
                return $this->stories->revise($identity, $actor, $data, $story);
            }
            $circle = null;
            if (! empty($data['circle_id'])) {
                abort_if($entry !== null || $actor['kind'] === 'market', 422);
                $groups = app(\App\Services\Marketplace\MakerCircles::class);
                $circle = $groups->circles()->where('id', $data['circle_id'])->lockForUpdate()->firstOrFail();
                $kind = $actor['kind'] === 'customer' ? 'person' : 'maker';
                $actorId = $actor['maker_id'] ?? $viewer->id;
                abort_unless($groups->seat($circle->id, $kind, $actorId)->where('status', 'member')->exists(), 403);
                if ($kind === 'person') {
                    $data['public_name'] = app(\App\Services\Marketplace\MakerCommunity::class)->names('person', [$viewer->id])->get($viewer->id) ?? abort(403);
                }
                if (! empty($data['recommended_maker_id'])) {
                    abort_unless(filled($data['body'] ?? null) && $jpeg !== null, 422, 'Include a photo and explain your recommendation.');
                    abort_if(Membership::where(['maker_id' => $data['recommended_maker_id'], 'identity_id' => $viewer->id, 'active' => true, 'role' => 'owner'])->exists(), 422);
                    Maker::where('status', 'approved')->findOrFail($data['recommended_maker_id']);
                }
            } else {
                abort_if(! empty($data['recommended_maker_id']), 422);
            }
            if ($entry === null && ! $circle && $actor['kind'] === 'customer' && ! config('marketplace.customer_posts')) {
                throw ValidationException::withMessages(['actor' => 'For now, public posts come from approved makers and market organizers. You can still comment on their stories.']);
            }
            if ($entry !== null) {
                CommunityEntry::visible()->forParticipant($viewer)->whereNull('parent_id')->lockForUpdate()->findOrFail($entry);
            }
            $answerTo = isset($data['reply_to_id']) ? (int) $data['reply_to_id'] : null;
            if ($answerTo && ! CommunityEntry::visible()->forParticipant($viewer)->where('parent_id', $entry)
                ->whereNull('reply_to_id')->lockForUpdate()->find($answerTo)) {
                throw ValidationException::withMessages(['reply_to_id' => 'That comment is unavailable. Choose another comment or cancel the reply.']);
            }
            $item = CommunityEntry::firstOrCreate(['identity_id' => $viewer->id, 'request_key' => $data['request_key']], [
                'parent_id' => $entry, 'reply_to_id' => $answerTo, 'actor_kind' => $actor['kind'], 'maker_id' => $actor['maker_id'], 'market_id' => $actor['market_id'],
                'public_name' => $actor['kind'] === 'customer' ? ($data['public_name'] ?? 'Market member') : $actor['name'],
                'body' => $data['body'] ?? null, 'status' => 'pending', 'story_context' => $story,
            ]);
            if ($item->reply_to_id !== $answerTo) {
                $request->request->remove('request_key');
                throw ValidationException::withMessages(['request_key' => 'You already sent this to a different conversation. Check My posts first.']);
            }
            // A retry belongs to one author, surface and submission. Never redirect a new post to another shop's receipt.
            abort_unless($item->maker_id === $actor['maker_id'] && $item->market_id === $actor['market_id']
                && $item->actor_kind === $actor['kind'] && $item->parent_id === $entry && ! $item->video_id, 409);
            if (($entry !== null || isset($data['profile_owner'])) && ! $item->wasRecentlyCreated) {
                $photo = CommunityPhoto::find($item->id);
                if ($item->body !== ($data['body'] ?? null) || $photo?->jpeg !== $jpeg
                    || ($photo && $photo->alt !== ($data['alt'] ?? null))
                    || ($actor['kind'] === 'customer' && $item->public_name !== ($data['public_name'] ?? 'Market member'))
                    || $item->status === 'withdrawn') {
                    // Preserve edits on validation, but never reuse a consumed submission key.
                    $request->request->remove('request_key');
                    throw ValidationException::withMessages(['request_key' => $entry === null
                        ? 'This post changed after submission. Check My posts before sending a new post.'
                        : 'This comment changed after submission. Check My posts before sending a new comment.']);
                }
            }
            if (($story || $item->story_context) && ! $item->wasRecentlyCreated) {
                $photo = CommunityPhoto::find($item->id);
                abort_unless($item->story_context == $story && $item->body === ($data['body'] ?? null)
                    && $photo?->jpeg === $jpeg && (! $photo || $photo->alt === ($data['alt'] ?? null))
                    && $item->status !== 'withdrawn', 409, 'This draft was already submitted. Check your posts.');
            }
            if ($item->wasRecentlyCreated && $entry === null && ! $circle && $actor['kind'] === 'customer'
                && ($data['show_on_profile'] ?? false) && ShopperShowcase::enabled()) {
                ShopperShowcase::includeNewPost($item);
            }
            if ($item->wasRecentlyCreated && isset($data['share_shop'])) {
                ProfileBusinessPosts::select($item, (int) $data['share_shop']);
            }
            if ($story && $item->wasRecentlyCreated) {
                $this->stories->check($item);
            }
            if ($circle && $item->wasRecentlyCreated) {
                DB::table('marketplace_circle_posts')->insert(['entry_id' => $item->id, 'circle_id' => $circle->id, 'recommended_maker_id' => $data['recommended_maker_id'] ?? null]);
            }
            if ($jpeg !== null && $item->wasRecentlyCreated) {
                CommunityPhoto::create(['entry_id' => $item->id, 'jpeg' => $jpeg, 'alt' => $data['alt'],
                    'feature_consented_at' => $request->boolean('feature_consent') ? now() : null]);
            }

            return $item;
        }, 3);
    }

    public function like(Request $request, int $entry, MarketplaceNotifications $notifications)
    {
        $viewer = $this->access->identity($request);
        abort_unless($viewer, 403);
        $request->validate(['liked' => 'required|boolean']);
        $liked = $request->boolean('liked');
        $item = DB::transaction(function () use ($viewer, $entry, $liked, $notifications) {
            $item = CommunityEntry::visible()->forParticipant($viewer)->lockForUpdate()->findOrFail($entry);
            if ($liked && $item->parent_id) {
                abort_if($viewer->id === $item->identity_id, 403);
            }
            $pair = ['entry_id' => $item->id, 'identity_id' => $viewer->id];
            $likes = DB::table('marketplace_community_likes');
            $changed = $liked ? $likes->insertOrIgnore($pair) : $likes->where($pair)->delete();
            if ($changed) {
                $notifications->communityLike($item, $viewer, $liked);
            }

            return $item;
        }, 3);

        if ($request->wantsJson()) {
            $fresh = CommunityEntry::forFeed($viewer)->findOrFail($item->id);

            return response()->json(['likes' => $fresh->likes_count, 'liked' => (bool) $fresh->viewer_likes,
                ...($item->parent_id ? ['top' => TopComment::thread($item->parent_id, $viewer)] : [])]);
        }

        return $this->returnToEntry($item, $viewer);
    }

    public function report(Request $request, int $entry, CommunityReports $reports)
    {
        $viewer = $this->access->identity($request) ?? abort(403);
        $reason = $reports->reason($request);
        $item = CommunityEntry::visible()->forParticipant($viewer)->findOrFail($entry);
        CommunityEntry::whereKey($item->id)->where('status', 'published')->whereNull('reported_at')->update(['reported_at' => now(), 'report_reason' => $reason]);

        return $this->returnToEntry($item, $viewer)->with('status', 'Sent to the marketplace team for review.');
    }

    public function withdraw(Request $request, int $entry)
    {
        $viewer = $this->access->identity($request);
        abort_unless($viewer, 403);
        DB::transaction(function () use ($viewer, $entry): void {
            $item = CommunityEntry::where('identity_id', $viewer->id)->lockForUpdate()->findOrFail($entry);
            $item->update(['status' => 'withdrawn']);
            $item->photo()->update(['featured_at' => null, 'feature_consented_at' => null]);
        });

        return redirect()->route('marketplace.public.community.mine')->with('status', 'Your contribution has been withdrawn.');
    }

    public function consent(Request $request, int $entry)
    {
        $viewer = $this->access->identity($request);
        abort_unless($viewer, 403);
        $request->validate(['allowed' => 'required|boolean']);
        DB::transaction(function () use ($viewer, $entry, $request): void {
            $item = CommunityEntry::where('identity_id', $viewer->id)->whereIn('status', ['pending', 'published'])->lockForUpdate()->findOrFail($entry);
            $photo = $item->photo()->lockForUpdate()->firstOrFail();
            if ($request->boolean('allowed')) {
                $photo->feature_consented_at ??= now();
            } else {
                $photo->feature_consented_at = null;
                $photo->featured_at = null;
            }
            $photo->save();
        });

        return redirect()->route('marketplace.public.community.mine')->with('status', 'Photo feature permission saved.');
    }

    public function photo(Request $request, int $entry)
    {
        $viewer = $this->access->identity($request);
        $item = CommunityEntry::findOrFail($entry);
        abort_unless($viewer?->id === $item->identity_id || CommunityEntry::visible()->forParticipant($viewer)->whereKey($entry)->exists(), 404);
        $photo = CommunityPhoto::findOrFail($entry);

        return response(base64_decode($photo->jpeg), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function featured(Request $request, CommunityPhotography $photography)
    {
        $viewer = $this->access->identity($request);
        $entries = CommunityEntry::featured()->forParticipant($viewer)->withAuthors($viewer)->latest('published_at')->orderByDesc('id')->paginate(12);

        return view('marketplace.community.featured', ['entries' => $entries, 'emptyCover' => $photography->craft('candles')]);
    }

    public function featuredPhoto(Request $request, int $entry)
    {
        CommunityEntry::visible()->forParticipant($this->access->identity($request))->findOrFail($entry);
        $photo = CommunityPhoto::whereNotNull('feature_consented_at')->whereNotNull('featured_at')->findOrFail($entry);

        return response(base64_decode($photo->jpeg), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
