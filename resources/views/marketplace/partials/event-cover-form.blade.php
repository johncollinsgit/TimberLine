<details class="event-cover-editor">
    <summary>{{ isset($market->cover_photo['version']) ? 'Manage event photo' : 'Add an event photo' }}</summary>
    <form class="stack" method="post" enctype="multipart/form-data" action="{{ route('marketplace.public.organizer.cover', $market->id) }}" data-event-cover-form>
        @csrf
        <label>Photo<input type="file" accept="image/jpeg,image/png,image/webp" name="photo" required></label>
        <label>Official website or Instagram source<input type="url" name="source" value="{{ $market->cover_photo['source'] ?? ($market->source?->external() ? $market->source->source_url : '') }}" placeholder="https://" required maxlength="1000"></label>
        <label>Photo credit<input name="credit" required maxlength="160" value="{{ $market->cover_photo['credit'] ?? '' }}"></label>
        <label>Describe the photo<input name="alt" required maxlength="200" value="{{ $market->cover_photo['alt'] ?? '' }}"></label>
        <label>Where can we feature this photo?<select name="scope"><option value="event">Only this event</option><option value="market">Other dates at this same market, too</option></select></label>
        <fieldset class="event-crop-controls"><legend>Position the photo</legend>
            <div class="event-crop-previews" data-crop-previews hidden>
                <figure><img data-crop-card alt=""><figcaption>Market card</figcaption></figure>
                <figure><img data-crop-hero alt=""><figcaption>Event page</figcaption></figure>
            </div>
            <label>Horizontal position<input type="range" min="0" max="100" name="focus_x" value="50"></label>
            <label>Vertical position<input type="range" min="0" max="100" name="focus_y" value="50"></label>
        </fieldset>
        <label class="check"><input type="checkbox" name="permission" value="1" required> I have permission for {{ \App\Services\Marketplace\MarketplaceBrand::name() }} to crop and publish this photo with the credit above.</label>
        <button class="button compact">Save event photo</button>
    </form>
    @if(isset($market->cover_photo['version']))
        <form method="post" action="{{ route('marketplace.public.organizer.cover', $market->id) }}">@csrf
            <button class="text-button" name="remove" value="1">Withdraw photo</button>
        </form>
    @endif
</details>
@php($post = app(\App\Services\Marketplace\MarketCovers::class)->instagram($market))
<details class="event-cover-editor">
    <summary>{{ $post ? 'Manage organizer Instagram post' : 'Add an Instagram post' }}</summary>
    <form class="stack" method="post" action="{{ route('marketplace.public.organizer.instagram', $market->id) }}">
        @csrf
        <label>Post or reel URL<input type="url" name="permalink" required maxlength="1000" placeholder="https://www.instagram.com/p/…/" value="{{ $post ? 'https://www.instagram.com/'.($post['type'] ?? 'p').'/'.$post['post'].'/' : '' }}"></label>
        <label>Instagram account<input name="handle" required maxlength="31" placeholder="@yourmarket" value="{{ $post['handle'] ?? '' }}"></label>
        <label>Post title<input name="title" required maxlength="120" placeholder="Meet this weekend’s makers" value="{{ $post['title'] ?? '' }}"></label>
        <label class="check"><input type="checkbox" name="official" value="1" required> This public post comes from our market’s account and we authorize a link to the original.</label>
        <button class="button compact">Save Instagram post</button>
    </form>
    @if($post)
        <form method="post" action="{{ route('marketplace.public.organizer.instagram', $market->id) }}">@csrf
            <button class="text-button" name="remove" value="1">Withdraw Instagram post</button>
        </form>
    @endif
</details>
