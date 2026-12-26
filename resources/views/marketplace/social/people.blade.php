@extends('marketplace.layout')
@section('title', 'Find people')
@section('page-class', 'stories-page')
@section('hide-footer', true)
@section('content')
<div class="stories-layout">
    @include('marketplace.partials.community-menu')
    <div class="stories-main people-directory">
        <header class="people-title">
            <div>
                <a class="people-back" href="{{ route('marketplace.public.stories') }}">
                    <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 5-7 7 7 7"/></svg>
                    Community
                </a>
                <h1>Find people</h1>
            </div>
            <a class="person-button" href="{{ route('marketplace.public.social.hub') }}#connections">
                @include('marketplace.partials.maker-glyph', ['glyph'=>'customers']) Friends
            </a>
        </header>
        @if($directory === null)
            <section class="people-empty">
                <h2>Choose a public name</h2>
                <p>Turn on profile discovery to find people and send friend requests.</p>
                <a class="person-button" href="{{ route('marketplace.public.social.hub') }}#preferences">Set up profile</a>
            </section>
        @else
            @php
                $find = route('marketplace.public.community.people');
            @endphp
            <form class="people-search" method="get" action="{{ $find }}" role="search">
                <input type="hidden" name="area" value="{{ $area }}">
                <label for="people-name" class="sr-only">Search by name or town</label>
                <input id="people-name" type="search" name="q" placeholder="Name or town" value="{{ $search }}" maxlength="100">
                @if($search !== '')
                    <a href="{{ $find }}?area={{ $area }}" aria-label="Clear search">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
                    </a>
                @endif
                <button aria-label="Search people">@include('marketplace.partials.icon', ['name'=>'search'])</button>
            </form>
            <section aria-labelledby="people-results">
                <div class="people-heading">
                    <h2 id="people-results">{{ $search !== '' ? 'Results' : ($area === 'following' ? 'People you follow' : ($area === 'all' ? 'Everyone' : 'Nearby')) }}</h2>
                    @if(count($areas) > 1)
                        <details class="people-area" data-market-menu>
                            <summary>@include('marketplace.partials.maker-glyph', ['glyph'=>'pin']) <span>{{ $areas[$area] }}</span> @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</summary>
                            <nav aria-label="Search area">
                                @foreach($areas as $code => $label)
                                    <a href="{{ route('marketplace.public.community.people', ['area'=>$code, 'q'=>$search === '' ? null : $search]) }}" @if($area===$code) aria-current="true" @endif>
                                        {{ $label }} @if($area===$code) @include('marketplace.partials.icon', ['name'=>'check']) @endif
                                    </a>
                                @endforeach
                            </nav>
                        </details>
                    @endif
                </div>
                <ul class="people-list">
                    @forelse($directory as $row)
                        @php
                            $id = $row->identity_id;
                            $profile = $profiles->get($id);
                            $edge = $edges->get($id);
                        @endphp
                        @continue(!$profile)
                        <li id="person-{{ $id }}">
                            <a href="{{ route('marketplace.public.social.profile', ['person', $id]) }}" class="person-link">
                                @include('marketplace.social.circle-avatar', ['label'=>$profile->public_name])
                                <span>
                                    <strong>{{ $profile->public_name }}</strong>
                                    @if($row->town)<small>{{ $row->town }}</small>@endif
                                    @if($profile->roles->isNotEmpty())
                                        <span class="person-roles">
                                            @foreach($profile->roles->pluck('role')->unique() as $role)
                                                <small>@include('marketplace.partials.icon', ['name'=>'check']) {{ $role }}</small>
                                            @endforeach
                                        </span>
                                    @endif
                                </span>
                            </a>
                            @include('marketplace.partials.person-follow', ['selected' => $followedPeople->has($id)])
                            @if($edge?->accepted)
                                <span class="person-status">@include('marketplace.partials.icon', ['name'=>'check']) Friends</span>
                            @elseif($edge?->requested_by == $identity->id)
                                <span class="person-status" role="status">@include('marketplace.partials.icon', ['name'=>'check']) Sent</span>
                            @elseif($edge?->requested_by)
                                <a class="person-button" href="{{ route('marketplace.public.social.hub', ['as' => 'person:'.$identity->id]) }}#connections">Review</a>
                            @else
                                <form action="{{ route('marketplace.public.social.friend', ['person', $id]) }}" method="post">
                                    @csrf
                                    <input type="hidden" name="actor" value="person:{{ $identity->id }}">
                                    <input type="hidden" name="action" value="request">
                                    <input type="hidden" name="from" value="people">
                                    <input type="hidden" name="q" value="{{ $search }}">
                                    <input type="hidden" name="area" value="{{ $area }}">
                                    <input type="hidden" name="page" value="{{ $directory->currentPage() }}">
                                    <button class="person-button" aria-label="Add {{ $profile->public_name }} as a friend">
                                        @include('marketplace.partials.maker-glyph', ['glyph'=>'plus']) Add friend
                                    </button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="people-empty">
                            <h3>{{ $noOtherProfiles ? 'No other public profiles yet' : ($search !== '' ? 'No matches here' : ($area === 'following' ? 'You haven’t followed anyone yet' : 'No profiles here yet')) }}</h3>
                            @if($area !== 'all' && !$noOtherProfiles)
                                <a class="person-button" href="{{ route('marketplace.public.community.people', ['area'=>'all', 'q'=>$search === '' ? null : $search]) }}">Search all areas</a>
                            @elseif($search !== '' || $directory->currentPage() > 1)
                                <a class="person-button" href="{{ $find }}?area=all">See everyone</a>
                            @else
                                <a class="person-button" href="{{ route('marketplace.public.social.hub') }}#circles">Explore circles</a>
                            @endif
                        </li>
                    @endforelse
                </ul>
                {{ $directory->links('marketplace.partials.pagination') }}
            </section>
        @endif
    </div>
    @include('marketplace.partials.community-maker-rail', ['following'=>false, 'starting'=>false])
</div>
@endsection
