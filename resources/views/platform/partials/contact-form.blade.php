@php
    $sourcePage = (string) ($sourcePage ?? 'everbranch_contact');
    $submitLabel = (string) ($submitLabel ?? 'Send message');
    $enterprise = $enterprise ?? false;
@endphp

<form method="POST" action="{{ route('evergrove.inquiries.store') }}" class="fb-contact-form">
    @csrf
    <input type="hidden" name="source_page" value="{{ $sourcePage }}" />

    @if (session('status'))
        <div class="fb-state fb-state--success text-sm">{{ session('status') }}</div>
    @endif

    <div class="fb-contact-form__grid">
        <label>
            Name
            <input name="name" type="text" value="{{ old('name') }}" required class="fb-input" />
            @error('name') <span>{{ $message }}</span> @enderror
        </label>
        <label>
            Email
            <input name="email" type="email" value="{{ old('email') }}" required class="fb-input" />
            @error('email') <span>{{ $message }}</span> @enderror
        </label>
    </div>

    @if($enterprise)
    <label>
        Company (optional)
        <input name="company" type="text" value="{{ old('company') }}" class="fb-input" maxlength="190" autocomplete="organization" />
        @error('company') <span>{{ $message }}</span> @enderror
    </label>
    @elseif(!($assisted ?? false))
    <div class="fb-contact-form__grid">
        <label>
            Company
            <input name="company" type="text" value="{{ old('company') }}" class="fb-input" />
        </label>
        <label>
            Website
            <input name="website" type="url" value="{{ old('website') }}" class="fb-input" placeholder="https://example.com" />
            @error('website') <span>{{ $message }}</span> @enderror
        </label>
    </div>

    @endif
    @if($enterprise)
    <label>
        Which departments and tools do you want to connect?
        <textarea name="pain_point" rows="4" class="fb-input" required maxlength="5000" placeholder="Tell us about your current software and what needs to work together.">{{ old('pain_point') }}</textarea>
        @error('pain_point') <span>{{ $message }}</span> @enderror
    </label>
    @elseif($assisted ?? false)
    <label>
        {{ $assistedKey === 'solo' ? 'What trade are you in, and what should your app help you do?' : 'What would you like your website and app to do?' }}
        <textarea name="pain_point" rows="3" class="fb-input" required maxlength="5000">{{ old('pain_point', $branch ? $branch.' — ' : '') }}</textarea>
        @error('pain_point') <span>{{ $message }}</span> @enderror
    </label>
    @else
    <label>
        What should be easier?
        <textarea name="pain_point" rows="5" class="fb-input" placeholder="Customers, jobs, messages, files, tasks, follow-ups...">{{ old('pain_point') }}</textarea>
        @error('pain_point') <span>{{ $message }}</span> @enderror
    </label>

    <label>
        What are you using now?
        <input name="current_tools" type="text" value="{{ old('current_tools') }}" class="fb-input" placeholder="Texts, email, spreadsheets, Shopify, QuickBooks..." />
    </label>

    @endif
    @if($enterprise || ($assisted ?? false))
        @include('onboarding.partials.us-business')
        <p class="text-sm">{{ $enterprise ? 'Quotes in USD. There’s no charge to request pricing.' : 'No charge today. We’ll confirm your setup and price before work begins.' }}</p>
    @endif
    <button type="submit" class="fb-btn fb-btn-primary min-h-12 w-full">{{ $submitLabel }}</button>
</form>
