<details class="mt-1 text-sm">
    <summary class="cursor-pointer py-3 font-semibold">{{ in_array($card['key'], $hiddenBranches ?? [], true) ? 'Hidden from my menu' : 'Manage Branch' }}</summary>
    <form method="POST" action="{{ route('marketing.modules.menu', ['tenant' => $branchTenant->slug, 'moduleKey' => $card['key']]) }}">
        @csrf @method('PUT')
        @if(in_array($card['key'], $hiddenBranches ?? [], true))
            <button name="hide" value="0" class="branch-directory__button branch-directory__button--quiet">Restore to my menu</button>
        @else
            <p class="mb-2">Only your menu changes. Access and billing stay the same.</p>
            <button name="hide" value="1" class="branch-directory__button branch-directory__button--quiet">Hide from my menu</button>
        @endif
    </form>
    @if($card['separate'] && ($canViewAgreement ?? false))
        <a href="{{ route('agreements.index', ['tenant' => $branchTenant->slug]) }}" class="mt-1 inline-flex min-h-11 items-center font-semibold underline">Review add-on terms</a>
    @endif
</details>
