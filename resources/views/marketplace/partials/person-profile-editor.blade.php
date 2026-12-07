@php($own = ($attachment['owner_id'] ?? null) === $viewerId ? $attachment : null)
<section id="person-profile" class="stack panel">
    <h2>Person behind this business</h2>
    @if($attachment)
        <p>
            @if(!$own)Another owner attached their public profile. You can replace or remove it.
            @elseif($own['kind'] === 'card')Your public introduction is attached as {{ $own['name'] }}.
            @else Your selected public page is attached to this shop.@endif
        </p>
        <form method="post" action="{{ route('marketplace.public.maker.profile.person', $maker->id) }}">
            @csrf<input type="hidden" name="mode" value="off">
            <button class="button secondary">Remove person profile</button>
        </form>
    @else
        <p>Your shop has no person profile attached. Add one if you’d like shoppers to meet you from your business and product pages.</p>
    @endif
    @if($choices->isNotEmpty())
        <details @if(old('mode') === 'page') open @endif>
            <summary>Use an existing public page</summary>
            <form class="stack" method="post" action="{{ route('marketplace.public.maker.profile.person', $maker->id) }}">
                @csrf<input type="hidden" name="mode" value="page">
                <label>Your personal page<select name="page_id" required><option value="">Choose a page you own</option>
                    @foreach($choices as $choice)<option value="{{ $choice->id }}" @selected((int) old('page_id', $own['page_id'] ?? 0) === $choice->id)>{{ $choice->name }}</option>@endforeach
                </select></label>
                <button class="button">Attach this public page</button>
            </form>
        </details>
    @endif
    <details @if(old('mode') === 'card' || ($own['kind'] ?? null) === 'card') open @endif>
        <summary>{{ ($own['kind'] ?? null) === 'card' ? 'Edit your personal introduction' : 'Create a personal introduction' }}</summary>
        <form class="stack" method="post" enctype="multipart/form-data" action="{{ route('marketplace.public.maker.profile.person', $maker->id) }}">
            @csrf<input type="hidden" name="mode" value="card">
            <p>Enter the details you want to publish as the person behind {{ $maker->name }}.</p>
            <label>Public name<input name="public_name" maxlength="100" required value="{{ old('public_name', $own['name'] ?? '') }}"></label>
            <label>Introduction<textarea name="introduction" maxlength="320">{{ old('introduction', $own['introduction'] ?? '') }}</textarea></label>
            <label>Public portrait (optional)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
            @if(!empty($own['photo']))<label class="check"><input type="checkbox" name="remove_photo" value="1">Remove public portrait</label>@endif
            <button class="button">Publish personal introduction</button>
        </form>
    </details>
</section>
