@props(['tenant'])

@if (app(\App\Services\Community\CommunityAccess::class)->allows($tenant, auth()->user(), 'watershed'))
    <a href="{{ route('watershed.fellowship', ['tenant' => $tenant->slug]) }}"
        class="mb-4 inline-flex items-center gap-2 rounded-lg border border-zinc-300 px-3 py-2 text-sm font-semibold hover:underline">
        <flux:icon.arrow-left aria-hidden="true" class="size-4" />
        Back to Watershed Fellowship
    </a>
@endif
