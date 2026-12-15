<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\PilotChecklist;
use App\Services\Marketplace\PilotReviews;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PilotReviewController extends Controller
{
    public function index(Request $request, PilotReviews $reviews)
    {
        $filters = $request->validate([
            'area' => ['sometimes', Rule::in(array_keys(PilotChecklist::AREAS))],
            'check' => 'sometimes|string|max:30', 'stage' => 'sometimes|integer|min:1|max:6',
            'page' => 'sometimes|integer|between:1,10000',
        ]);
        $report = $reviews->overview();
        $area = $filters['area'] ?? 'daily';
        $choices = $report['checks'][$area];
        $next = collect($choices)->search(fn ($row) => filled($row['blocked']))
            ?: collect($choices)->search(fn ($row) => ! $row['complete']) ?: array_key_first($choices);
        $key = $filters['check'] ?? $next;
        abort_unless(isset($choices[$key]), 404);
        $selected = $choices[$key];
        $stage = (int) ($filters['stage'] ?? $selected['next']);
        abort_unless(in_array($stage, $selected['environments'], true), 404);
        $history = $reviews->history($key, $stage);
        $imports = $key === 'imports' ? $reviews->failedImports()->limit(12)->get() : collect();

        return response()->view('marketplace.pilot-checks',
            $report + compact('area', 'choices', 'key', 'selected', 'stage', 'history', 'imports'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, string $area, string $key, int $stage, PilotReviews $reviews)
    {
        abort_unless(in_array($stage, PilotChecklist::CHECKS[$area][$key][1] ?? [], true), 404);
        $today = $reviews->today();
        $daily = $area === 'daily';
        $target = route('marketplace.operator.pilot-checks', ['area' => $area, 'check' => $key, 'stage' => $stage]);
        // Never flash private operator input back to the session on a failed review.
        $rules = [
            'day' => 'required|date_format:Y-m-d', 'previous' => 'required|integer|min:0',
            'count' => 'nullable|integer|min:0', 'result' => ['required', 'string', Rule::in(array_keys(PilotReviews::RESULTS))],
            'performed' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today, $daily ? Rule::in([$today]) : 'after_or_equal:2000-01-01'],
            'reference' => ['required', 'string', 'regex:/^[a-zA-Z][a-zA-Z0-9_-]{1,20}[-_][a-zA-Z0-9_-]{1,44}$/D', 'not_regex:/\d{13,}/'],
            'note' => ['required', 'string', 'min:5', 'max:220', 'not_regex:~@|://|www\.|[<>]|(?:\d[\s.-]*){10,}~i'],
            'backup' => ['nullable', 'string', 'min:2', 'max:60', 'regex:/^[\pL][\pL \'-]+$/u'],
            'follow_up' => 'required_if:result,hold,rollback|nullable|date_format:Y-m-d|after_or_equal:'.$today,
            'verified' => 'accepted_if:result,pass', 'resolved' => 'sometimes|accepted',
        ];
        if ($daily || $key === 'operations') {
            $rules['backup'][] = 'required_if:result,pass';
        }
        $validator = Validator::make($request->post(), $rules, [
            'reference.regex' => 'Use a redacted record ID such as QA-184. Leave out URLs, contact details and account numbers.',
            'note.not_regex' => 'Remove URLs, contact details and account numbers from this note.',
            'verified.accepted_if' => 'Confirm you reviewed the evidence for this environment.',
            'backup.required_if' => 'Name the backup operator for this check.',
        ]);
        if ($validator->fails()) {
            return $request->expectsJson()
                ? response()->json(['errors' => $validator->errors()], 422)
                : redirect()->to($target)->withErrors($validator)->withFragment('record');
        }
        $reviews->record($key, $stage, $request->user(), $validator->validated());

        return redirect()->to($target)->with('status', 'Review recorded in HQ. No settings or transactions changed.');
    }
}
