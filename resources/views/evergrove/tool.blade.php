@php
    $content = is_array($content ?? null) ? $content : [];
    $tool = is_array($tool ?? null) ? $tool : [];
    $toolKey = (string) ($toolKey ?? 'project_estimate');
    $businessSizes = is_array($content['business_sizes'] ?? null) ? $content['business_sizes'] : [];
    $timelines = is_array($content['timeline_options'] ?? null) ? $content['timeline_options'] : [];
    $budgetRanges = is_array($content['budget_ranges'] ?? null) ? $content['budget_ranges'] : [];
    $brandAssets = (array) ($content['brand_assets'] ?? []);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head', [
        'app_name' => 'Evergrove Software',
        'title' => $tool['title'] ?? 'Evergrove Calculator',
        'description' => $tool['summary'] ?? 'Evergrove planning calculator.',
        'brand_assets' => $brandAssets,
    ])
</head>
<body class="eg-public-body">
    @include('evergrove.partials.nav')

    <main class="eg-tool-page">
        <section class="eg-tool-hero" aria-label="Calculator overview">
            <a href="/#tools" class="eg-text-link">Back to Evergrove tools</a>
            <p class="eg-kicker">Planning tool</p>
            <h1>{{ $tool['title'] ?? 'Calculator' }}</h1>
            <p>{{ $tool['summary'] ?? '' }}</p>
        </section>

        <section class="eg-section" aria-label="Calculator">
            <div class="grid gap-6 lg:grid-cols-[1fr_0.9fr]">
                <article class="fb-card p-6" data-premium-surface>
                    <div data-evergrove-calculator data-tool-key="{{ $toolKey }}" class="space-y-5">
                        @if($toolKey === 'ai_roi')
                            <div class="grid gap-4 md:grid-cols-2">
                                <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                                    Hours repeated weekly
                                    <input data-calc-input="hours" type="number" min="0" required max="10000" step="0.01" value="8" class="fb-input mt-2" />
                                </label>
                                <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                                    Loaded hourly cost
                                    <input data-calc-input="hourly" type="number" min="0" required max="10000" step="0.01" value="55" class="fb-input mt-2" />
                                </label>
                            </div>
                            <div class="grid gap-4 md:grid-cols-2">
                                <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                                    Automatable percent
                                    <input data-calc-input="percent" type="number" min="0" required max="100" step="1" value="45" class="fb-input mt-2" />
                                </label>
                                <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                                    Monthly tool cost estimate
                                    <input data-calc-input="cost" type="number" min="0" required max="1000000" step="0.01" value="250" class="fb-input mt-2" />
                                </label>
                            </div>
                        @elseif($toolKey === 'automation_savings')
                            <div class="grid gap-4 md:grid-cols-2">
                                <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                                    Manual handoffs per week
                                    <input data-calc-input="handoffs" type="number" min="0" required max="1000000" step="1" value="40" class="fb-input mt-2" />
                                </label>
                                <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                                    Minutes per handoff
                                    <input data-calc-input="minutes" type="number" min="0" required max="1000000" step="0.01" value="12" class="fb-input mt-2" />
                                </label>
                            </div>
                            <div class="grid gap-4 md:grid-cols-2">
                                <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                                    Loaded hourly cost
                                    <input data-calc-input="hourly" type="number" min="0" required max="10000" step="0.01" value="45" class="fb-input mt-2" />
                                </label>
                                <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                                    Automation coverage percent
                                    <input data-calc-input="percent" type="number" min="0" required max="100" step="1" value="55" class="fb-input mt-2" />
                                </label>
                            </div>
                        @else
                            @include('evergrove.partials.project-fields')
                        @endif

                        @if($toolKey !== 'project_estimate')
                            <div class="grid gap-4 md:grid-cols-2">
                                @if($toolKey === 'automation_savings')
                                    <label class="block text-sm font-semibold">Monthly software cost ($)
                                        <input data-calc-input="cost" type="number" required min="0" max="1000000" step="0.01" value="0" class="fb-input mt-2" />
                                    </label>
                                @endif
                                <label class="block text-sm font-semibold">One-time setup ($)
                                    <input data-calc-input="setup" type="number" required min="0" max="10000000" step="0.01" value="0" class="fb-input mt-2" />
                                </label>
                            </div>
                            <a href="/tools/project-estimate?service=software" class="eg-text-link">Estimate a custom build</a>
                        @endif

                        <div class="border border-[var(--fb-border)] bg-[var(--fb-surface-subtle)] p-5">
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-[var(--fb-text-muted)]">{{ $tool['result_label'] ?? 'Estimated result' }}</p>
                            <p data-calc-result aria-live="polite" class="mt-2 text-3xl font-semibold text-[var(--fb-text-primary)]">Choose your inputs</p>
                            <p data-calc-note class="mt-2 text-sm text-[var(--fb-text-secondary)]">Adjust the inputs to frame the discussion.</p>
                        </div>
                    </div>
                </article>

                <form method="POST" action="{{ route('evergrove.inquiries.store') }}" class="fb-card p-6 space-y-4" data-premium-surface>
                    @csrf
                    <input type="hidden" name="source_page" value="{{ $toolKey }}" />
                    <input type="hidden" name="calculator_payload" data-calc-payload value="" />

                    @if (session('status'))
                        <div class="fb-state fb-state--success text-sm">{{ session('status') }}</div>
                    @endif

                    <div>
                        <h2 class="text-lg font-semibold text-[var(--fb-text-primary)]">Send this estimate to Evergrove</h2>
                        <p class="mt-1 text-sm text-[var(--fb-text-secondary)]">The calculator output will be attached to your project notes.</p>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                            Name
                            <input name="name" type="text" value="{{ old('name') }}" required class="fb-input mt-2" />
                            @error('name') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                        </label>
                        <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                            Email
                            <input name="email" type="email" value="{{ old('email') }}" required class="fb-input mt-2" />
                            @error('email') <span class="mt-1 block text-xs text-red-600">{{ $message }}</span> @enderror
                        </label>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                            Company
                            <input name="company" type="text" value="{{ old('company') }}" class="fb-input mt-2" />
                        </label>
                        <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                            Website
                            <input name="website" type="url" value="{{ old('website') }}" class="fb-input mt-2" placeholder="https://example.com" />
                        </label>
                    </div>

                    <div class="grid gap-4 md:grid-cols-3">
                        <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                            Size
                            <select name="business_size" class="fb-input mt-2">
                                <option value="">Select one</option>
                                @foreach($businessSizes as $key => $label)
                                    <option value="{{ $key }}" @selected(old('business_size') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                            Timeline
                            <select name="timeline" class="fb-input mt-2">
                                <option value="">Select one</option>
                                @foreach($timelines as $key => $label)
                                    <option value="{{ $key }}" @selected(old('timeline') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                            Budget
                            <select name="budget_range" class="fb-input mt-2">
                                <option value="">Select one</option>
                                @foreach($budgetRanges as $key => $label)
                                    <option value="{{ $key }}" @selected(old('budget_range') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>

                    <label class="block text-sm font-semibold text-[var(--fb-text-primary)]">
                        What should be easier?
                        <textarea name="pain_point" rows="5" class="fb-input mt-2">{{ old('pain_point') }}</textarea>
                    </label>

                    <button type="submit" class="fb-btn fb-btn-primary">Send estimate</button>
                </form>
            </div>
        </section>
    </main>
    @include('evergrove.partials.footer')


</body>
</html>
