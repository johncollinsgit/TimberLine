<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\EventPickupLine;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use App\Services\Marketplace\EventPickupReview;
use App\Services\Marketplace\MarketplaceAccess;
use Illuminate\Http\Request;

final class EventPickupReviewController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private EventPickupReview $reviews) {}

    private function member(Request $request): Identity
    {
        return $this->access->identity($request) ?? abort(403);
    }

    public function work(Request $request, int $makerId, int $line)
    {
        $this->access->maker($request, $makerId);
        $data = $request->validate(['action' => 'required|in:start,complete']);
        $this->reviews->work($this->member($request), $makerId, $line, $data['action']);

        return back()->with('status', $data['action'] === 'start' ? 'Work started.' : 'Work marked complete.');
    }

    public function maker(Request $request, int $makerId, int $line)
    {
        $this->access->maker($request, $makerId);

        return $this->submit($request, $makerId, $line);
    }

    public function shopper(Request $request, int $line)
    {
        return $this->submit($request, null, $line);
    }

    private function submit(Request $request, ?int $makerId, int $line)
    {
        $member = $this->member($request);
        $request->validate(['message' => 'required|string|max:1500', 'revision' => 'required|integer|min:0']);
        $this->reviews->submit($member, $makerId, $line, $request->input('message'), $request->integer('revision'));

        return back()->with('status', 'Your private note is with the marketplace team.');
    }

    public function index(Request $request)
    {
        $resolved = $request->boolean('resolved');
        $queue = Operation::where(['kind' => EventPickupReview::QUEUE, 'status' => $resolved ? 'resolved' : 'open'])
            ->select('subject_id');
        $reviews = EventPickupLine::whereIn('order_line_id', $queue)->with('line.order', 'line.maker')
            ->orderBy('updated_at', $resolved ? 'desc' : 'asc')->orderBy('order_line_id')->simplePaginate(25)->withQueryString();

        return response()->view('marketplace.pickup.disputes', compact('reviews', 'resolved'))->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request, int $line)
    {
        $data = $request->validate(['decision' => 'required|in:refund,arrange',
            'decision_note' => 'required|string|max:1000', 'revision' => 'required|integer|min:1']);
        $this->reviews->decide($request->user(), $line, $data['decision'], $data['decision_note'], $request->integer('revision'));

        return redirect()->route('marketplace.operator.pickup.disputes', ['resolved' => 1])
            ->withFragment('pickup-review-'.$line)->with('status', 'Decision recorded. No payment was changed.');
    }
}
