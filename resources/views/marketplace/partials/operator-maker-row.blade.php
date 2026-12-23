@php($makerDetail = 'maker-'.$maker->id)
<details class="mm-record maker-application-row" data-mm-row data-mm-status="{{ $maker->status }}" data-mm-detail="{{ $makerDetail }}" @if(request('detail') === $makerDetail) open @endif>
    <summary>
        <span class="mm-record-copy">
            <strong>{{ $maker->name }}</strong>
            <small>{{ collect([$maker->city, $maker->tenant_id ? 'Everbranch connected' : 'Standalone maker'])->filter()->join(' · ') }}</small>
        </span>
        <span class="badge">{{ $maker->status === 'pending' ? 'In review' : ucfirst($maker->status) }}</span>
    </summary>
    <div class="mm-record-body">
        <section class="panel" aria-label="{{ $maker->name }} review">
            <p class="preserve-lines">{{ $maker->story }}</p>
            <div class="inline-actions">
                @if($maker->status === 'pending')
                    <form action="{{ route('marketplace.operator.maker', $maker->id) }}" method="post">
                        @csrf
                        <button class="button compact" name="status" value="approved">Approve maker page</button>
                    </form>
                @endif
                <a class="button compact secondary" data-mm-profile-link href="{{ route('marketplace.operator.maker.detail', ['id'=>$maker->id, ...request()->only(['q','status','from','to','maker','customer','include_test','detail','review','maker_page'])]) }}">View maker details</a>
            </div>
            @if($maker->status === 'pending')
                <p class="fine-print">Approval publishes the maker page. Payments go through a separate review.</p>
                <details class="maker-status"><summary>Change status</summary>
            @endif
            <form action="{{ route('marketplace.operator.maker', $maker->id) }}" method="post" class="inline-actions">
                @csrf
                <label>Status<select name="status">@foreach(['pending','approved','suspended'] as $status)<option value="{{ $status }}" @selected($maker->status===$status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
                <button class="button compact secondary">Update maker</button>
            </form>
            @if($maker->status === 'pending')</details>@endif
        </section>
    </div>
</details>
