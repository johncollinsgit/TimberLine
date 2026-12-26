@if(!empty($person) && $person->roles->isNotEmpty())
    @include('marketplace.social.poll-style')
    <span class="mm-circle-roles">
        @foreach($person->roles->unique('role') as $role)
            <a href="{{ $role['url'] }}" aria-label="{{ $role['role'] }} · {{ $role['name'] }}" @class(['mm-circle-role', 'mm-circle-org' => $role['market_id']])>
                <svg aria-hidden="true" width="14" height="14" viewBox="0 0 20 20" fill="currentColor"><path d="M10 0l3 1.7 3.4.4 1.1 3.2L20 8l-1 3.4.1 3.4-3 1.8-2.2 2.6-3.9-.5-3.9.5-2.2-2.6-3-1.8.1-3.4L0 8l2.5-2.7 1.1-3.2L7 1.7Z"/><path d="m6 10 2.6 2.6 5.3-5.3" fill="none" stroke="white" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/></svg>
                {{ $role['market_id'] ? 'Organizer' : 'Maker' }}
            </a>
        @endforeach
    </span>
@endif
