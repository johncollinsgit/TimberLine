@php
    $move = $domainMoves->get($domain->id);
    $moveUrl = route('managed-website.domains.move', ['domain' => $domain, 'tenant' => $tenant->id]);
@endphp
<details class="mt-2 min-w-0" @if($move) open @endif>
    <summary class="cursor-pointer py-3 text-sm font-semibold text-emerald-900">Move to another website</summary>
    @if($move && $moveTargets->has($move['destination']))
        <p class="text-sm">Move <strong>{{ $domain->hostname }}</strong> from {{ $tenant->name }} to <strong>{{ $moveTargets->get($move['destination']) }}</strong>.</p>
        <p class="mt-1 text-sm">Add these records within 24 hours. Your current website stays connected until verification succeeds.</p>
        <dl class="mt-2 grid gap-1 text-sm">
            @foreach(['TXT name' => $move['name'], 'TXT value' => $move['value'], 'CNAME for '.$domain->hostname => $move['routing']] as $label => $record)
                <dt class="font-semibold">{{ $label }}</dt>
                <dd><code class="break-all">{{ $record }}</code> <button type="button" class="min-h-11 px-2 underline" data-domain-copy="{{ $record }}" aria-label="Copy {{ $label }}">Copy</button></dd>
            @endforeach
        </dl>
        <form method="POST" action="{{ $moveUrl }}" class="eb-domain-actions">@csrf
            <input type="hidden" name="move_id" value="{{ $move['id'] }}">
            <button class="eb-admin-button eb-admin-button--primary" type="submit" name="action" value="complete">Verify and move</button>
            <button class="eb-admin-button" type="submit" name="action" value="cancel">Cancel move</button>
        </form>
    @else
        <form method="POST" action="{{ $moveUrl }}" class="grid min-w-0 gap-2">@csrf
            <label class="text-sm font-semibold" for="destination-{{ $domain->id }}">New website for {{ $domain->hostname }}</label>
            <select class="min-h-11 w-full min-w-0 rounded-lg border border-zinc-300 bg-white p-2 text-base" id="destination-{{ $domain->id }}" name="destination" required>
                <option value="">Choose a published website</option>
                @foreach($moveTargets as $siteId => $name)
                    <option value="{{ $siteId }}">{{ $name }}</option>
                @endforeach
            </select>
            <p class="text-sm">Only the address moves. Orders and customers stay with {{ $tenant->name }}.</p>
            <button class="eb-admin-button justify-self-start" type="submit" name="action" value="start">Get verification records</button>
        </form>
    @endif
</details>
