@php($scope = ['tenant' => request()->attributes->get('current_tenant')->slug])
<x-layouts::app.sidebar title="Review customers">
    <flux:main>
        <main class="eb-contacts">
            @include('marketing.customers.store-style')
            <header>
                <h1>Review customers</h1>
                <a href="{{ route('marketing.customers', $scope) }}">Cancel</a>
            </header>
            <p>{{ $preview['count'] }} ready · {{ count($preview['rows']) - $preview['count'] }} skipped. Existing contacts and marketing permissions stay unchanged.</p>
            @if($preview['ignored'])<p>Ignored columns include {{ implode(', ', array_slice($preview['ignored'], 0, 6)) }}.</p>@endif
            @if($preview['count'])
                <form action="{{ route('marketing.customers.import', $scope) }}" method="POST">
                    @csrf
                    <input type="hidden" name="token" value="{{ $preview['token'] }}">
                    <button class="primary" name="confirmed" value="1">Import {{ $preview['count'] }} {{ \Illuminate\Support\Str::plural('customer', $preview['count']) }}</button>
                </form>
            @endif
            <section class="people" aria-label="CSV review">
                @foreach($preview['rows'] as $row)
                    <article>
                        <div class="person">
                            <strong>{{ $row['line'] }} · {{ trim(($row['values']['first_name'] ?? '').' '.($row['values']['last_name'] ?? '')) }}</strong>
                            <span>{{ $row['values']['email'] ?? '' }} {{ $row['values']['phone'] ?? '' }}</span>
                        </div>
                        @if($row['existing'])
                            <a href="{{ route('marketing.customers.show', [$row['existing']] + $scope) }}">{{ $row['reason'] }}</a>
                        @else
                            <span>{{ $row['reason'] ?? 'Ready' }}</span>
                        @endif
                    </article>
                @endforeach
            </section>
        </main>
    </flux:main>
</x-layouts::app.sidebar>
