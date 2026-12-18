@if($planLink || ($billingPortal ?? null))
    <div class="branch-directory__header-links">
        @if($planLink)<a class="branch-directory__button branch-directory__button--quiet" href="{{ $planLink }}">Review plan and included tools</a>@endif
        @if($billingPortal ?? null)
            <details class="w-full text-sm">
                <summary class="cursor-pointer py-3 font-semibold">Manage or cancel a subscription</summary>
                <p class="mb-3">Review the subscription and effective date in billing. Canceling a plan affects everyone using its included tools. Hiding a Branch leaves charges unchanged.</p>
                <form method="POST" action="{{ $billingPortal }}">
                    @csrf
                    <button type="submit" class="branch-directory__button">Open billing</button>
                </form>
            </details>
        @endif
    </div>
@endif
