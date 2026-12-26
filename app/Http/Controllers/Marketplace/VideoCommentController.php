<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\MakerVideo;
use App\Services\Marketplace\CommunityReports;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\VideoComments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VideoCommentController extends Controller
{
    public function __construct(private MarketplaceAccess $access, private VideoComments $comments) {}

    public function store(Request $request, int $videoId): RedirectResponse|JsonResponse
    {
        $viewer = $this->access->identity($request) ?? abort(403);
        $video = MakerVideo::published()->findOrFail($videoId);
        $destination = $this->comments->returnUrl($request, $video);
        try {
            $data = $request->validate([
                'reply_to' => 'nullable|integer|min:1',
                'request_key' => 'required|uuid', 'video_revision' => 'required|integer|min:0',
                'actor' => 'required|string|max:40', 'public_name' => 'nullable|string|max:100',
                'body' => 'required|string|max:1500', 'promise' => 'required|accepted',
            ], ['promise.accepted' => 'Please agree to keep this conversation welcoming.', 'body.required' => 'Write your comment first.']);
        } catch (ValidationException $error) {
            throw $error->errorBag('videoComment'.$videoId)->redirectTo($destination);
        }
        $entry = $this->comments->submit($viewer, $video, $data, $request);
        $published = $entry->status === 'published';
        if ($request->expectsJson()) {
            return response()->json(['status' => $entry->status, 'next_key' => (string) Str::uuid(),
                'message' => $published ? 'Posted' : 'In review',
                'url' => $published ? VideoComments::discussionUrl($entry) : null])
                ->header('Cache-Control', 'private, no-store');
        }

        return redirect()->to($destination)->with('video_comment_'.$videoId, $published ? 'Posted' : 'In review. Your comment is waiting for review.');
    }

    public function show(Request $request, int $entry): RedirectResponse
    {
        $item = VideoComments::visible()->forParticipant($this->access->identity($request))->with('video')->findOrFail($entry);
        abort_unless($item->video->commentsEnabled() && $item->video->isPlayable(), 404);

        return redirect()->to(VideoComments::discussionUrl($item));
    }

    public function like(Request $request, int $videoId, int $entry): RedirectResponse|JsonResponse
    {
        $viewer = $this->access->identity($request) ?? abort(403);
        $request->validate(['liked' => 'required|boolean', 'video_revision' => 'required|integer|min:0']);
        [$video, $result] = $this->comments->react($viewer, $videoId, $request->integer('video_revision'), $entry, $request->boolean('liked'));

        return $request->expectsJson()
            ? response()->json($result)->header('Cache-Control', 'private, no-store')
            : redirect()->to($this->comments->returnUrl($request, $video));
    }

    public function report(Request $request, int $videoId, int $entry, CommunityReports $reports): RedirectResponse
    {
        $viewer = $this->access->identity($request) ?? abort(403);
        $video = MakerVideo::published()->findOrFail($videoId);
        $destination = $this->comments->returnUrl($request, $video);
        $comment = CommunityEntry::published($videoId)->forParticipant($viewer)->where('identity_id', '!=', $viewer->id)->findOrFail($entry);
        try {
            $reason = $reports->reason($request);
        } catch (ValidationException $error) {
            throw $error->errorBag('videoReport'.$entry)->redirectTo($destination);
        }
        CommunityEntry::whereKey($comment->id)->where('status', 'published')->whereNull('reported_at')
            ->update(['reported_at' => now(), 'report_reason' => $reason]);

        return redirect()->to($destination)->with('video_comment_'.$videoId, 'Sent to the marketplace team for review.');
    }

    public function withdraw(Request $request, int $videoId, int $entry): RedirectResponse
    {
        $viewer = $this->access->identity($request) ?? abort(403);
        $video = MakerVideo::published()->findOrFail($videoId);
        $comment = CommunityEntry::where('identity_id', $viewer->id)->where('video_id', $videoId)
            ->where('video_revision', $video->revision)->findOrFail($entry);
        $comment->update(['status' => 'withdrawn']);

        return redirect()->to($this->comments->returnUrl($request, $video))->with('video_comment_'.$videoId, 'Your comment was withdrawn.');
    }
}
