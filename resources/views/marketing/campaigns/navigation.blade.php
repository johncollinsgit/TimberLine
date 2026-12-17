<nav class="cm-nav" aria-label="Campaign management">
    <a href="{{ route('marketing.campaigns') }}" @if(request()->routeIs('marketing.campaigns*')) aria-current="page" @endif>Campaigns</a>
    <a href="{{ route('marketing.groups') }}" @if(request()->routeIs('marketing.groups*')) aria-current="page" @endif>Audience groups</a>
</nav>
@if($errors->any())
    <div class="cm-error" role="alert">
        @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>
@endif
