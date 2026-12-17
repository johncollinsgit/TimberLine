<details>
    <summary>Who can manage the TR directory?</summary>
    <p>Give an approved organizer access to the TR maker list, logo and colors. Access ends when this date passes or the assignment is revoked.</p>
    @forelse($managers as $person)
        <form method="post" action="{{ route('marketplace.operator.tr.access') }}">
            @csrf
            <input type="hidden" name="assignment" value="{{ $person['id'] }}">
            <strong>{{ $person['name'] }}</strong><small>{{ $person['date'] }}</small>
            <button class="outline" name="enabled" value="{{ $person['active'] ? 0 : 1 }}">{{ $person['active'] ? 'Revoke access' : 'Grant access' }}</button>
        </form>
    @empty
        <p>There are no approved organizers for upcoming TR dates.</p>
    @endforelse
    <a class="outline" href="{{ route('marketplace.operator.venues.design', \App\Services\Marketplace\TravelersRest::VENUE) }}">Customize TR page</a>
</details>
