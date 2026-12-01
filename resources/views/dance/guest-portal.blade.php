@extends('dance.layout')

@push('head')
    @vite('resources/css/dance-portal.css')
@endpush

@section('content')
    <main class="dance-portal dance-auth">
        <div class="dance-auth-photo">
            <img src="/dance/images/private-lesson.webp" alt="Ballet dancers practicing in the studio" width="800" height="1050">
        </div>
        <section class="dance-auth-body" aria-labelledby="account-title">
            <div class="dance-auth-inner">
                <h1 id="account-title">@yield('auth-heading')</h1>
                <p class="dance-auth-intro">@yield('auth-intro')</p>
                @if(session('status'))
                    <p role="status" class="portal-notice">{{ session('status') }}</p>
                @endif
                @if($errors->any())
                    <div class="portal-error" role="alert">
                        @foreach($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif
                @yield('auth-form')
            </div>
        </section>
    </main>
@endsection
