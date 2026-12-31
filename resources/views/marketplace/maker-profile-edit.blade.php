@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTab'=>'profile', 'consoleTitle'=>'Public profile'])
@section('title', 'Edit your public profile')
@section('content')
<div class="page-shell narrow">
    <h1>Edit your public profile</h1>
    <a class="text-link" href="{{ route('marketplace.public.maker.guide', $maker->id) }}">Shop launch</a>
    @include('marketplace.partials.shop-window-editor')
    @if($maker->status === 'pending')
        <a class="button secondary" href="{{ route('marketplace.public.maker.shop-preview', $maker->id) }}">Preview shop</a>
    @endif
    @if($maker->status === 'approved')<a class="text-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">View {{ $maker->name }}’s profile</a>@endif
    <form class="stack panel" method="post" action="{{ route('marketplace.public.maker.profile.save', $maker->id) }}">
        @csrf
        @foreach(\App\Services\Marketplace\MakerProfile::FIELDS as $field => $label)
            <label>{{ $label }}
                @if(in_array($field, ['location', 'experience'], true))
                    <input name="{{ $field }}" maxlength="{{ $field === 'location' ? 120 : 160 }}" value="{{ old($field, $bio[$field] ?? '') }}">
                @else
                    <textarea name="{{ $field }}" maxlength="600" rows="3">{{ old($field, $bio[$field] ?? '') }}</textarea>
                @endif
            </label>
        @endforeach
        <button class="button">Save public profile</button>
    </form>
    @if($choices->isNotEmpty() || $linked)
    <form class="stack panel" method="post" action="{{ route('marketplace.public.maker.profile.save', $maker->id) }}">
        @csrf <input type="hidden" name="edit_businesses" value="1">
        <fieldset><legend>Businesses and projects</legend>
            <p>Choose the shops whose products and videos you want to feature here.</p>
            @forelse($choices as $choice)
                <label class="form-choice"><input type="checkbox" name="business_ids[]" value="{{ $choice->id }}" @checked(in_array($choice->id, old('business_ids', $linked)))><span>{{ $choice->name }}</span></label>
            @empty<p>You can feature a business once you own another approved maker page.</p>@endforelse
        </fieldset>
        <button class="button">Save featured businesses</button>
    </form>
    @endif
    @include('marketplace.partials.person-profile-editor')
    <section class="panel" id="gallery"><h2>Photo gallery</h2>
        <form method="post" action="{{ route('marketplace.public.maker.photos.store', $maker->id) }}" enctype="multipart/form-data" class="stack">
            @csrf<label>Photo<input type="file" name="photo" required accept="image/jpeg,image/png,image/webp"></label>
            <label>Caption<input name="caption" maxlength="180" required placeholder="What’s happening in this photo?"></label>
            <button class="button">Add photo</button>
        </form>
        @foreach(app(\App\Services\Marketplace\MakerProfile::class)->photos($maker) as $photo => $caption)
            <form method="post" action="{{ route('marketplace.public.maker.photos.destroy', [$maker->id, $photo]) }}" class="inline-actions">@csrf @method('delete')
                <img class="maker-photo-preview" src="{{ route('marketplace.public.maker.photos.preview', [$maker->id, $photo]) }}" alt="{{ $caption }}" width="112" height="84" loading="lazy">
                <span>{{ $caption }}</span><button class="text-button" aria-label="Remove {{ $caption }}">Remove photo</button>
            </form>
        @endforeach
    </section>
</div>
@endsection
