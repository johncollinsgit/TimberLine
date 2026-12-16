<!DOCTYPE html>
<html lang="en">
<head>@include('partials.head', ['title' => 'Choose your template'])</head>
<body class="fb-public-body eb-studio-support-body">
    @include('platform.partials.studio-support-nav')
    <main class="eb-builder">
        <header class="eb-builder-heading">
            @if(config('self_service.registration_enabled') && !auth()->check())
                @include('onboarding.partials.account-steps', ['currentStep' => 'template'])
            @endif
            <h1>Choose a template.</h1>
            <p>You’ll choose your website design separately.</p>
            @guest
                <a class="fb-btn fb-btn-secondary mt-3 min-h-12 w-full sm:w-auto" href="{{ route('platform.start', ['intent' => 'store']) }}">Start an online store · {{ \App\Support\PublicPricing::storeMonthly() }}/month</a>
            @endguest
        </header>
        @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
        <form action="{{ route('platform.build.save') }}" method="post" class="eb-builder-layout">
            @csrf
            <div>
                @php($branchNames = collect($modules)->pluck('display_name', 'key'))
                <fieldset class="eb-template-grid">
                    <legend class="sr-only">Your business</legend>
                    @foreach($templates as $template)
                        <label class="eb-template-choice">
                            <input type="radio" name="template" value="{{ $template['key'] }}" required @checked(old('template', $selectedTemplate) === $template['key']) aria-label="{{ $template['label'] }}" aria-describedby="template-description-{{ $template['key'] }}">
                            <img src="{{ asset($template['image']) }}" width="720" height="450" alt="" loading="{{ $loop->index < 2 ? 'eager' : 'lazy' }}" decoding="async">
                            <span class="eb-template-copy">
                                <strong>{{ $template['label'] }}</strong>
                                <span id="template-description-{{ $template['key'] }}">
                                    {{ $template['description'] }}
                                    <span class="eb-template-suggestions">
                                        <b>Suggested Branches</b>
                                        {{ $branchNames->only($template['branches'])->implode(' · ') }}
                                    </span>
                                </span>
                            </span>
                        </label>
                    @endforeach
                </fieldset>
            </div>
            <aside class="eb-builder-summary" aria-label="Your setup">
                <div>
                    <h2>{{ $summary['name'] }}</h2>
                    @if(config('self_service.trial_enabled', true))
                        <p class="eb-template-trial">Try your private workspace for {{ config('module_catalog.offers.standard.trial.days', 14) }} days. No card. No automatic charge.</p>
                        <p class="eb-builder-note">You can draft and preview a website. Publishing and taking payments require separate setup.</p>
                        <h3 class="mt-4 text-sm font-semibold">To activate</h3>
                    @endif
                    <dl>
                        <div><dt>Setup</dt><dd>${{ number_format($summary['setup_cents'] / 100) }}</dd></div>
                        <div><dt>Monthly</dt><dd>${{ number_format($summary['monthly_cents'] / 100) }}</dd></div>
                        <div class="eb-builder-total"><dt>Setup + first month</dt><dd>${{ number_format($summary['due_before_tax_cents'] / 100) }}</dd></div>
                    </dl>
                    <p class="eb-builder-note">{{ \App\Support\PublicPricing::summary() }}</p>
                    <p class="eb-builder-note">Before applicable tax. <a href="{{ route('platform.modules.explore') }}" class="underline">Included tools</a></p>
                    <button class="fb-btn fb-btn-primary" name="continue" value="1"><x-everbranch.action-leaf />{{ $accountsAvailable ? (config('self_service.trial_enabled', true) ? 'Start free trial' : 'Continue to account') : 'Continue with help' }}</button>
                    <button class="fb-btn fb-btn-secondary" type="submit">Save template</button>
                    <p class="eb-builder-note">Payment and activation are separate steps.</p>
                    <details><summary>Need a hand?</summary><p><a href="{{ route('platform.request-access') }}">Request assisted setup</a></p><p>Teams, Trajectory, and Markets &amp; Makers are priced separately. Existing agreements keep their terms.</p></details>
                </div>
            </aside>
        </form>
    </main>
</body>
</html>
