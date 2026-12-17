@php($scope = ['tenant' => request()->attributes->get('current_tenant')->slug])
<x-layouts::app.sidebar title="Add customer">
    <flux:main>
        <main class="eb-contacts add">
            @include('marketing.customers.store-style')
            <header>
                <h1>Add customer</h1>
                <a href="{{ route('marketing.customers', $scope) }}">Cancel</a>
            </header>
            @if($matches->isNotEmpty())
                <div role="alert">This contact matches an existing customer. Open their profile or check the details.</div>
                <section class="people" aria-label="Possible duplicates">
                    @foreach($matches as $match)
                        <article>
                            <a class="person" href="{{ route('marketing.customers.show', [$match] + $scope) }}">
                                <strong>{{ trim($match->first_name.' '.$match->last_name) ?: 'View customer' }} {{ $match->archived_at ? ' (archived)' : '' }}</strong>
                                <span>{{ $match->email }} {{ $match->phone }}</span>
                            </a>
                        </article>
                    @endforeach
                </section>
            @endif
            <form method="POST" action="{{ route('marketing.customers.store-create', $scope) }}" class="editor">
                @csrf
                @foreach(['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone'] as $key => $label)
                    @if($key === 'email')<p>Enter an email or phone number.</p>@endif
                    <label>{{ $label }}
                        <input name="{{ $key }}" value="{{ $contact[$key] ?? old($key) }}" autocomplete="off"
                            type="{{ ['phone' => 'tel', 'email' => 'email'][$key] ?? 'text' }}"
                            maxlength="{{ ['phone' => 40, 'email' => 255][$key] ?? 120 }}">
                        @error($key)<span role="alert">{{ $message }}</span>@enderror
                    </label>
                @endforeach
                <label class="wide">Private notes
                    <textarea maxlength="4000" rows="3" name="notes">{{ $contact['notes'] ?? old('notes') }}</textarea>
                    @error('notes')<span role="alert">{{ $message }}</span>@enderror
                </label>
                <button class="primary wide">Save customer</button>
            </form>
        </main>
    </flux:main>
</x-layouts::app.sidebar>
