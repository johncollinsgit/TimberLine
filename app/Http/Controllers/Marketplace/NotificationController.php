<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use App\Models\Marketplace\ProductReview;
use App\Services\Marketplace\ActivityEmails;
use App\Services\Marketplace\ConversationSignIn;
use App\Services\Marketplace\MakerCircles;
use App\Services\Marketplace\MakerCommunity;
use App\Services\Marketplace\MarketNotices;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceNotifications;
use App\Services\Marketplace\OrderEmailItem;
use App\Services\Marketplace\ReturnStudy;
use App\Services\Marketplace\VideoAlertPreferences;
use App\Services\Marketplace\VideoComments;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function counts(Request $request, MarketplaceNotifications $notifications)
    {
        $shop = $request->validate(['shop' => 'nullable|integer|min:1'])['shop'] ?? null;
        $counts = $notifications->badges($request, $shop);
        abort_unless($counts, 403);

        return response()->json([
            'total' => (int) $counts->total, 'chats' => (int) $counts->chats, 'shop_chats' => (int) $counts->shop_chats,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, MarketplaceAccess $access, MarketplaceNotifications $notifications)
    {
        $identity = $access->identity($request);
        if (! $identity) {
            return app(ConversationSignIn::class)->start($request, 'alerts');
        }

        $messages = $request->boolean('messages');
        $items = $notifications->alerts($identity)
            ->when($messages, fn ($q) => $q->whereIn('kind', MarketplaceNotifications::MESSAGES))
            ->orderByDesc('created_at')->orderByDesc('event_key')->paginate(20)->withQueryString();

        $storyAlerts = $notifications->storyDiscussions($identity, $items->getCollection());
        $videoAlerts = $notifications->videoDiscussions($identity, $items->getCollection());

        $chatShops = $items->getCollection()->map(fn ($item) => match ($item->kind) {
            'shopper_chat' => $item->subject_id,
            'maker_chat' => $item->maker_id,
            'maker_joined' => $item->subject_id,
            default => null,
        })->filter()->unique();
        $shops = Maker::where('status', 'approved')->whereIn('id', $chatShops)
            ->get(['id', 'name', 'slug', 'image_url'])->keyBy('id');

        // Only use notices already scoped by inbox() to this buyer or current shop owner.
        // Never select a product by guessing from the text of a private message.
        $orderNotices = $items->getCollection()->whereIn('kind', ['buyer_order_message', 'maker_order_message']);
        $products = [];
        if ($orderNotices->isNotEmpty()) {
            $store = $access->store();
            $orders = Order::whereKey($orderNotices->pluck('subject_id'))->where('status', 'paid')
                ->where('review_required', false)->where('test_mode', false)->where('currency', 'USD')
                ->with(['lines.maker', 'checkout'])->get()->keyBy('id');
            foreach ($orderNotices as $notice) {
                $order = $orders->get($notice->subject_id);
                if (! $order) {
                    continue;
                }
                $lines = $notice->kind === 'maker_order_message'
                    ? $order->lines->whereStrict('maker_id', $notice->maker_id)
                    : $order->lines;
                if ($lines->count() !== 1 || $lines->first()->maker?->status !== 'approved') {
                    continue;
                }
                $product = OrderEmailItem::snapshot($order, $store, $lines->first());
                if (($product['quantity'] ?? 0) > 0) {
                    $products[$notice->event_key] = $product;
                }
            }
        }

        $boothLines = $items->getCollection()->where('kind', 'pickup_booth')->pluck('subject_id');
        $boothOrders = $boothLines->isEmpty() ? [] : OrderLine::whereKey($boothLines)
            ->whereIn('order_id', Order::forBuyer($identity)->where('test_mode', false)->select('id'))->pluck('order_id', 'id');
        $reviewIds = $items->getCollection()->where('kind', MarketplaceNotifications::PRODUCT_REVIEW_DECISION)->pluck('subject_id');
        $reviewUpdates = $reviewIds->isEmpty() ? collect() : ProductReview::decidedFor($identity)->whereKey($reviewIds)
            ->with('line.order.checkout')->get(['id', 'order_line_id'])->keyBy('id');

        // A date can be canceled after a booth alert was sent. Recheck the visible dates together.
        $boothDates = $items->getCollection()->where('kind', MarketplaceNotifications::MAKER_BOOTH)->pluck('subject_id');
        $canceledBooths = [];
        if ($boothDates->isNotEmpty()) {
            $markets = Market::whereKey($boothDates)->get(['id', 'name']);
            app(MarketNotices::class)->attach($markets);
            $canceledBooths = $markets->filter(fn ($market) => $market->hasCancellationNotice)->pluck('name', 'id');
        }

        $study = app(ReturnStudy::class)->choice($identity);
        $circleAlerts = app(MakerCircles::class)->noticeTargets($identity, $items->getCollection(), app(MakerCommunity::class));

        return response()->view('marketplace.notifications', compact('study', 'identity', 'storyAlerts', 'circleAlerts', 'videoAlerts', 'items', 'messages', 'shops', 'products', 'boothOrders', 'canceledBooths', 'reviewUpdates'))->header('Cache-Control', 'private, no-store');
    }

    public function study(Request $request, MarketplaceAccess $access, ReturnStudy $study)
    {
        $identity = $access->identity($request) ?? abort(403);
        $data = $request->validate(['enabled' => 'required|boolean', 'version' => 'required|string|max:80', 'scope' => 'nullable|in:private_replies']);
        if (($data['scope'] ?? null) === 'private_replies') {
            $enabled = $request->boolean('enabled');
            $study->choosePrivateReplies($identity, $enabled, $data['version']);

            return redirect(route('marketplace.public.account.notifications').'#return-study')
                ->with('study_result', $enabled ? 'Private reply measurement is on.' : 'Your private reply study data was deleted.')
                ->with('study_private_changed', true);
        }
        $study->choose($identity, $request->boolean('enabled'), $data['version']);

        return to_route('marketplace.public.account.notifications')
            ->with('study_result', $request->boolean('enabled') ? 'You joined the study.' : 'Your study data was deleted.');
    }

    public function preferences(Request $request, MarketplaceAccess $access, VideoAlertPreferences $preferences)
    {
        $identity = $access->identity($request);
        if (! $identity) {
            return redirect()->route('marketplace.public.account');
        }
        $id = $request->validate(['video' => 'nullable|integer|min:1'])['video'] ?? null;
        $video = $id ? $preferences->video($identity, (int) $id) : null;
        $videoMuted = $video && $preferences->isMuted($identity->id, $video->id);
        // The list is on the settings overview. A focused video has just one mute control.
        $muted = $id ? null : $preferences->mutedVideos($identity);

        return response()->view('marketplace.notification-preferences', compact('identity', 'id', 'video', 'videoMuted', 'muted'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function activityEmail(Request $request, MarketplaceAccess $access, ActivityEmails $activity)
    {
        $identity = $access->identity($request) ?? abort(403);
        $request->validate(['enabled' => 'required|boolean']);
        $enabled = $request->boolean('enabled');
        $activity->set($identity, $enabled);

        return to_route('marketplace.public.account.notifications.preferences', [], 303)
            ->with('activity_result', $enabled ? 'Activity emails are on.' : 'Activity emails are off.');
    }

    public function videoAlerts(Request $request, MarketplaceAccess $access, VideoAlertPreferences $preferences)
    {
        $identity = $access->identity($request) ?? abort(403);
        $data = $request->validate(['enabled' => 'required|boolean', 'video' => 'nullable|integer|min:1', 'view' => 'nullable|in:video,settings']);
        $enabled = $request->boolean('enabled');
        if ($video = ($data['video'] ?? null)) {
            $preferences->set($identity, (int) $video, $enabled);

            return to_route('marketplace.public.account.notifications.preferences', ($data['view'] ?? null) === 'video' ? ['video' => $video] : [], 303)
                ->with('video_alerts_result', $enabled ? 'Removed from muted videos.' : 'Video muted.');
        }
        $identity->update(['video_notices_muted_at' => $enabled ? null : now()]);

        return to_route('marketplace.public.account.notifications.preferences', [], 303)
            ->with('video_alerts_result', $enabled ? 'Video alerts are on.' : 'Video alerts are off.');
    }

    public function openDiscussion(Request $request, MarketplaceAccess $access, MarketplaceNotifications $notifications, string $key)
    {
        $identity = $access->identity($request) ?? abort(403);
        $page = $request->validate(['page' => 'nullable|integer|min:1|max:10000'])['page'] ?? 1;

        // The event belongs to the recipient. Resolve it again after moderation, blocks or a change of owner.
        $query = $notifications->inbox($identity)->where('event_key', $key);
        $entry = $notifications->videoDiscussions($identity, (clone $query)->get())->get($key);
        if (! $entry) {
            return redirect()->route('marketplace.public.account.notifications', [], 303)
                ->with('status', 'This discussion is no longer available.');
        }

        $query->whereNull('read_at')->update(['read_at' => now()]);

        return redirect()->to(VideoComments::discussionUrl($entry), 303)->with('opened_video_notice', [
            'video' => $entry->video_id, 'entry' => $entry->id, 'page' => (int) $page,
        ]);
    }

    public function openMessage(Request $request, MarketplaceAccess $access, MarketplaceNotifications $notifications, string $key)
    {
        $identity = $access->identity($request) ?? abort(403);
        $from = $request->validate(['page' => 'nullable|integer|min:1|max:10000']);
        $alerts = $from + ($request->boolean('messages') ? ['messages' => 1] : []);
        $destination = $notifications->conversationDestination($identity, $key);
        if (! $destination) {
            return to_route('marketplace.public.account.notifications', $alerts, 303)->with('status', 'This message is no longer available.');
        }

        [$route, $params] = $destination;
        if (! isset($params['message'])) {
            return to_route($route, $params, 303);
        }

        return to_route($route, $params + [
            'alerts' => $request->boolean('messages') ? 'messages' : 'all',
            'alerts_page' => $from['page'] ?? 1,
        ], 303)->withFragment('message-'.$params['message']);
    }

    public function openCircle(Request $request, MarketplaceAccess $access, MarketplaceNotifications $notifications, MakerCircles $circles, MakerCommunity $social, string $key)
    {
        $identity = $access->identity($request) ?? abort(403);
        $page = $request->validate(['page' => 'nullable|integer|min:1|max:10000'])['page'] ?? 1;
        $query = $notifications->inbox($identity)->where('event_key', $key)->where('kind', 'social_circle');
        $notice = (clone $query)->first() ?? abort(404);
        $target = $circles->noticeTargets($identity, collect([$notice]), $social)->get($key);
        if (! $target) {
            return to_route('marketplace.public.account.notifications', ['page' => $page > 1 ? $page : null], 303)
                ->with('status', 'This circle invitation or membership is no longer available.');
        }
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return to_route('marketplace.public.social.circle', ['id' => $target['id'], 'alerts_page' => $page], 303)
            ->withFragment($target['anchor']);
    }

    public function openProductReview(Request $request, MarketplaceAccess $access, MarketplaceNotifications $notifications, string $key)
    {
        $identity = $access->identity($request) ?? abort(403);
        $page = $request->validate(['page' => 'nullable|integer|min:1|max:10000'])['page'] ?? 1;
        $notice = $notifications->alerts($identity)->where('kind', MarketplaceNotifications::PRODUCT_REVIEW_DECISION)->where('event_key', $key);
        $id = $notice->value('subject_id');
        $line = $id ? ProductReview::decidedFor($identity)->with('line:id,order_id')->find($id)?->line : null;
        if (! $line) {
            return to_route('marketplace.public.account.notifications', [], 303)->with('status', 'This review is no longer available.');
        }

        $notice->whereNull('read_at')->update(['read_at' => now()]);

        return to_route('marketplace.public.reviews.show', [$line->order_id, $line->id], 303)
            ->with('opened_review_notice', [
                'buyer' => $identity->id, 'review' => (int) $id, 'page' => (int) $page, 'key' => $key,
            ]);
    }

    public function read(Request $request, MarketplaceAccess $access, MarketplaceNotifications $notifications, ?string $key = null)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $query = $notifications->alerts($identity);
        if ($request->boolean('messages')) {
            $query->whereIn('kind', MarketplaceNotifications::MESSAGES);
        }
        if ($key !== null) {
            $query->where('event_key', $key)->firstOrFail();
        }
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return redirect()->route('marketplace.public.account.notifications', $request->boolean('messages') ? ['messages' => 1] : []);
    }
}
