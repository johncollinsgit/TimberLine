<?php

namespace App\Http\Controllers;

use App\Models\ServiceInquiry;
use App\Services\Bud\BudConversationService;
use App\Services\Bud\PublicBudTranscriptNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PublicBudConversationController extends Controller
{
    public function store(Request $request, PublicBudTranscriptNotifications $notifications): JsonResponse
    {
        $validated = $request->validate([
            'conversation_id' => ['required', 'string', 'max:120'],
            'source_page' => ['nullable', 'string', 'max:120'],
            'page_url' => ['nullable', 'url', 'max:300'],
            'question' => ['required', 'string', 'max:5000'],
            'visitor_email' => ['nullable', 'email:rfc', 'max:254'],
            'reply' => ['nullable', 'string', 'max:5000'],
            'transcript' => ['nullable', 'array', 'max:20'],
            'transcript.*.role' => ['nullable', 'string', 'max:40'],
            'transcript.*.text' => ['nullable', 'string', 'max:5000'],
            'context' => ['nullable', 'array'],
            'context.source' => ['nullable', 'string', 'max:80'],
            'context.surface' => ['nullable', 'string', 'max:80'],
            'context.scenario' => ['nullable', 'string', 'max:80'],
            'context.pane' => ['nullable', 'string', 'max:80'],
            'context.type' => ['nullable', 'string', 'max:120'],
            'context.customer' => ['nullable', 'string', 'max:120'],
        ]);

        $validated['context'] = collect($validated['context'] ?? [])->only(['source', 'surface', 'scenario', 'pane', 'type', 'customer'])->all();
        $validated['context']['offer_summary'] = (string) config('product_surfaces.public_offer.summary', '');
        $validated['context']['surface'] = 'public';
        $transcript = $this->cleanTranscript($validated['transcript'] ?? []);

        $conversation = app(BudConversationService::class)->respond(
            (string) ($validated['question'] ?? ''),
            is_array($validated['context'] ?? null) ? (array) $validated['context'] : [],
            $transcript,
        );

        $sourcePage = $this->nullableText($validated['source_page'] ?? 'everbranch_promo_bud', 120)
            ?? 'everbranch_promo_bud';
        $pageUrl = $this->nullableText($validated['page_url'] ?? null, 300);
        $question = $this->text($validated['question'] ?? '', 5000);
        $reply = $this->text((string) ($conversation['reply'] ?? ''), 5000);
        $context = is_array($validated['context'] ?? null) ? $validated['context'] : [];

        $notifications->record($request->session()->getId(), $validated['conversation_id'], [
            'name' => 'Bud Visitor',
            'company' => $this->nullableText($this->contextCompany($context), 190),
            'website' => $pageUrl,
            'current_tools' => $this->nullableText($this->contextTools($context), 1000),
            'pain_point' => $this->nullableText("Question: {$question}\n\nBud reply: {$reply}", 5000),
            'source_page' => $sourcePage,
            'calculator_payload' => [
                'page_url' => $pageUrl,
                'context' => $context,
                'bud_follow_up' => $conversation['follow_up'],
            ],
        ], $question, $reply, $sourcePage === 'everbranch_promo_bud' ? $conversation['follow_up'] : null, $validated['visitor_email'] ?? null);

        $recipient = trim((string) config('everbranch.bud.support_email', ''));

        return response()->json([
            'ok' => true,
            'conversation_id' => $validated['conversation_id'],
            'support_email' => $recipient,
            'reply' => $reply,
            'confidence' => $conversation['confidence'] ?? 'medium',
            'uncertain' => (bool) ($conversation['uncertain'] ?? false),
            'follow_up' => $conversation['follow_up'] ?? null,
        ], 201);
    }

    public function finish(Request $request, PublicBudTranscriptNotifications $notifications): Response
    {
        $validated = $request->validate(['conversation_id' => ['required', 'string', 'max:120']]);
        $notifications->finish($request->session()->getId(), $validated['conversation_id']);

        return response()->noContent();
    }

    public function confirmEmail(Request $request, ServiceInquiry $inquiry, PublicBudTranscriptNotifications $notifications): Response
    {
        if ($request->isMethod('POST')) {
            $notifications->verifyVisitor($inquiry);
        }

        return response()->view('platform.bud-confirm-email', ['confirmed' => $request->isMethod('POST')])
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * @param  array<int, array<string, mixed>>  $transcript
     * @return array<int, array{role:string,text:string}>
     */
    protected function cleanTranscript(array $transcript): array
    {
        return collect($transcript)
            ->map(function (mixed $row): ?array {
                if (! is_array($row)) {
                    return null;
                }

                $role = $this->text($row['role'] ?? 'unknown', 40);
                $text = $this->text($row['text'] ?? '', 5000);

                if ($text === '') {
                    return null;
                }

                return [
                    'role' => $role !== '' ? $role : 'unknown',
                    'text' => $text,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function contextCompany(array $context): ?string
    {
        $scenario = $this->nullableText($context['scenario'] ?? null, 80);

        if ($scenario === null) {
            return 'Everbranch promo chat';
        }

        return Str::headline($scenario.' promo chat');
    }

    protected function contextTools(array $context): ?string
    {
        $parts = collect([
            $this->nullableText($context['source'] ?? null, 80),
            $this->nullableText($context['scenario'] ?? null, 80),
            $this->nullableText($context['pane'] ?? null, 80),
            $this->nullableText($context['type'] ?? null, 120),
            $this->nullableText($context['customer'] ?? null, 120),
        ])->filter()->values();

        return $parts->isEmpty() ? null : $parts->join(' | ');
    }

    protected function text(mixed $value, int $limit): string
    {
        return Str::limit(trim((string) $value), $limit, '');
    }

    protected function nullableText(mixed $value, int $limit): ?string
    {
        $text = $this->text($value, $limit);

        return $text !== '' ? $text : null;
    }
}
