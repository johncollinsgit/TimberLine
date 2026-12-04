@php
    $field = static fn (string $key, mixed $fallback = ''): mixed => old($key, $profile->{$key} ?? $fallback);
    $logoUrl = $theme['light_logo_url'];
    $darkLogoUrl = $theme['dark_logo_url'];
    $phoneToken = chr(123).chr(123).'PHONE'.chr(125).chr(125);
    $websiteToken = chr(123).chr(123).'WEBSITE'.chr(125).chr(125);
    $emailToken = chr(123).chr(123).'EMAIL'.chr(125).chr(125);
@endphp

<x-layouts::app.sidebar :title="'Customize '.$theme['display_name']">
    <div class="tenant-brand-editor mx-auto w-full max-w-[1240px] space-y-5 px-3 py-5 sm:px-6">
        <header class="tenant-brand-editor__hero">
            <div>
                <h1>Customize workspace</h1>
                <p>Manage the name, tagline and logos your team uses for this business.</p>
            </div>
            <div class="tenant-brand-editor__hero-mark" aria-hidden="true">
                <img src="{{ $logoUrl }}" alt="">
            </div>
        </header>

        @if (session('status'))
            <div class="tenant-brand-editor__notice" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="tenant-brand-editor__error" role="alert">
                <strong>One or more brand settings need attention.</strong>
                <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="grid gap-6 xl:grid-cols-[minmax(0,1.12fr)_minmax(320px,.88fr)]">
            <form method="POST" action="{{ route('tenant.brand.update') }}" class="tenant-brand-card tenant-brand-form">
                @csrf @method('PUT')
                <input type="hidden" name="edit_scope" value="identity">
                <h2>Workspace identity</h2>
                <div class="tenant-brand-field-grid">
                    <label>Workspace display name<input name="display_name" value="{{ $field('display_name', $theme['display_name']) }}" maxlength="120" required></label>
                    <label>Tagline (optional)<input name="tagline" value="{{ $field('tagline', $theme['tagline']) }}" maxlength="180"></label>
                </div>
                <div class="tenant-brand-form__actions"><button type="submit" class="tenant-brand-button tenant-brand-button--primary">Save workspace brand</button></div>
            </form>

            <aside class="tenant-brand-card tenant-brand-assets">
                <div class="tenant-brand-card__heading"><div><h2>Logos and app icon</h2></div><p>PNG, JPG, or WebP · 2 MB max</p></div>
                @foreach ([
                    ['light_logo', 'Light logo', $logoUrl, 'Used on light workspace surfaces.'],
                    ['dark_logo', 'Dark logo', $darkLogoUrl, 'For dark backgrounds and connected brand assets.'],
                    ['icon', 'App icon', $theme['icon_url'], 'Used for compact workspace UI.'],
                ] as [$slot, $label, $url, $description])
                    <form method="POST" action="{{ route('tenant.brand.assets.upload', $slot) }}" enctype="multipart/form-data" class="tenant-brand-upload">
                        @csrf
                        <img src="{{ $url }}" alt="{{ $label }} preview"><div><strong>{{ $label }}</strong><small>{{ $description }}</small><input type="file" name="asset" accept="image/png,image/jpeg,image/webp" required><button type="submit">Replace</button></div>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('tenant.brand.reset') }}" class="mt-4">@csrf<button type="submit" class="tenant-brand-reset">Reset to safe default</button></form>
            </aside>
        </section>

        @if($kit !== [])
            <section class="tenant-brand-card tenant-brand-kit">
                <div class="tenant-brand-card__heading"><div><span>Collins launch kit</span><h2>Ready to customize and use</h2></div><p>Templates use editable {{ $phoneToken }}, {{ $websiteToken }}, and {{ $emailToken }} tokens. Contact details are intentionally not prefilled.</p></div>
                <div class="tenant-brand-kit__grid">
                    @foreach($kit as $item)
                        <a href="{{ route('tenant.brand.kit.download', $item['key']) }}" class="tenant-brand-kit__item">
                            <span class="tenant-brand-kit__file">{{ strtoupper(pathinfo($item['download'], PATHINFO_EXTENSION)) }}</span>
                            <span><strong>{{ $item['label'] }}</strong><small>{{ $item['type'] }}</small></span><span aria-hidden="true">↓</span>
                        </a>
                    @endforeach
                </div>
                @if($assets->isNotEmpty())
                    <details class="tenant-brand-library"><summary>View uploaded brand asset history ({{ $assets->count() }})</summary><div>@foreach($assets as $asset)<span>{{ $asset->label }} · {{ $asset->created_at?->format('M j, Y') }}</span>@endforeach</div></details>
                @endif
            </section>
        @elseif($assets->isNotEmpty())
            <section class="tenant-brand-card tenant-brand-kit"><details class="tenant-brand-library"><summary>View uploaded brand asset history ({{ $assets->count() }})</summary><div>@foreach($assets as $asset)<span>{{ $asset->label }} · {{ $asset->created_at?->format('M j, Y') }}</span>@endforeach</div></details></section>
        @endif
    </div>

    <style>
        .tenant-brand-editor { color:#243b33; }
        .tenant-brand-editor__hero, .tenant-brand-card { background:#fff; border:1px solid #d6e1d9; border-radius:16px; padding:clamp(16px,3vw,28px); }
        .tenant-brand-editor__hero, .tenant-brand-card__heading { display:flex; align-items:center; justify-content:space-between; gap:1rem; flex-wrap:wrap; }
        .tenant-brand-editor__hero h1 { font:650 clamp(1.55rem,3vw,2.15rem)/1.18 var(--eb-font-ui,system-ui); }
        .tenant-brand-editor__hero p, .tenant-brand-card__heading p, .tenant-brand-upload small { color:#52665d; }
        .tenant-brand-editor__hero-mark { background:#fff; border:1px solid #dae2dc; border-radius:10px; padding:10px; }
        .tenant-brand-editor__hero-mark img { display:block; width:min(140px,25vw); max-height:66px; object-fit:contain; }
        .tenant-brand-card h2 { font-size:1.15rem; font-weight:650; }
        .tenant-brand-field-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr)); gap:12px; margin:18px 0; }
        .tenant-brand-field-grid label, .tenant-brand-upload div, .tenant-brand-kit__item strong, .tenant-brand-library span { display:block; }
        .tenant-brand-field-grid input { width:100%; min-height:44px; margin-top:4px; padding:8px 12px; border:1px solid #a9b9af; border-radius:8px; background:#fff; }
        .tenant-brand-button, .tenant-brand-reset, .tenant-brand-upload button { min-height:44px; border:1px solid #a9b9af; border-radius:8px; padding:8px 14px; font-weight:600; color:#235b4e; cursor:pointer; }
        .tenant-brand-button--primary { background:#235b4e; border-color:#235b4e; color:#fff; }
        .tenant-brand-upload { display:grid; grid-template-columns:52px minmax(0,1fr); gap:12px; align-items:start; padding:16px 0; border-bottom:1px solid #d6e1d9; }
        .tenant-brand-upload img { background:#f6f7f3; width:52px; height:52px; object-fit:contain; border-radius:8px; }
        .tenant-brand-upload input, .tenant-brand-upload small { display:block; max-width:100%; margin:4px 0 8px; }
        .tenant-brand-kit__grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr)); gap:10px; margin-block:16px; }
        .tenant-brand-kit__item { display:flex; align-items:center; gap:8px; min-height:48px; padding:10px; border:1px solid #d6e1d9; border-radius:8px; }
        .tenant-brand-kit__file { color:#235b4e; font-size:.8rem; }
        .tenant-brand-editor__notice, .tenant-brand-editor__error { padding:12px 16px; border-radius:8px; background:#edf4f0; }
        .tenant-brand-editor__error { color:#812f26; background:#fff0eb; }
        .tenant-brand-editor :focus-visible { outline:3px solid #9b681d; outline-offset:3px; }
    </style>
</x-layouts::app.sidebar>
