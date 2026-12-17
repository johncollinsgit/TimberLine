@php
    $tenant = request()->attributes->get('current_tenant');
    $scope = ['tenant' => $tenant->slug];
    $archived = $filters['status'] === 'archived';
    $canAdd = $paid || app(\App\Services\Onboarding\SelfServiceTrialService::class)->activeForTenant($tenant);
    $directory = route('marketing.customers', $scope);
    $canText = $paid && app(\App\Services\Marketing\StoreMarketingAccess::class)->permissions($tenant->id)['sms'] && auth()->user()?->canAccessMarketing();
@endphp
<x-layouts::app.sidebar title="Customers">
    <flux:main>
        <main class="eb-contacts" data-message-customer-url="{{ $canText ? route('marketing.messages.send') : '' }}" data-bulk-action-url="{{ $paid ? route('marketing.customers.bulk-archive', $scope) : '' }}">
            @include('marketing.customers.store-style')
            @php
                $site = $paid ? \App\Models\TenantSite::query()->forTenant($tenant)->first() : null;
            @endphp
            @if($site)
                @include('managed-website.catalog.nav')
            @endif
            @include('onboarding.partials.trial-status', ['tenant' => $tenant])
            <header>
                <h1>Customers</h1>
                @if($canAdd)<a class="primary" href="{{ route('marketing.customers.create', $scope) }}">Add customer</a>@endif
            </header>
            @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
            @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
            <form class="finder" method="GET" action="{{ $directory }}">
                <input type="hidden" name="tenant" value="{{ $tenant->slug }}">
                <input type="search" aria-label="Search customers" name="search" value="{{ $filters['search'] }}" placeholder="Name, email, phone or notes" maxlength="150">
                <select name="status" aria-label="Customer status">
                    <option value="active">Active</option>
                    <option value="archived" @selected($archived)>Archived</option>
                </select>
                <button>Search</button>
            </form>
            <div class="tools">
                <strong>{{ number_format($customers->total()) }} {{ $archived ? 'archived' : 'active' }}</strong>
                @if($filters['search'] || $archived)<a href="{{ $directory }}">Clear filters</a>@endif
                @if(!$paid && $canText)<a href="{{ route('marketing.messages.send', $scope) }}">Text customers</a>@endif
            </div>
            @if($paid)
                <details @if($errors->any()) open @endif>
                    <summary>Manage customers</summary>
                    <div class="tools actions">
                        @if($site)<a href="{{ route('managed-website.customers.index', $scope) }}">Store accounts</a>@endif
                        @if($canText)<a href="{{ route('marketing.messages.send', $scope) }}">Text customers</a>@endif
                        <a href="{{ route('marketing.customers.export', $scope + request()->only('status', 'search')) }}">Export CSV</a>
                    </div>
                    <form action="{{ route('marketing.customers.import.preview', $scope) }}" enctype="multipart/form-data" method="POST" class="upload">
                        @csrf
                        <label>Import customers from CSV (up to 500)
                            <input type="file" required name="file" accept=".csv,text/csv">
                        </label>
                        <p>Include Email or Phone. First Name, Last Name and Notes are optional. Importing never opts anyone into marketing.</p>
                        <button class="primary">Review file</button>
                    </form>
                </details>
            @endif
            <section class="people" aria-label="Customer list">
                @forelse($customers as $profile)
                    <article>
                        <a class="person" href="{{ route('marketing.customers.show', [$profile] + $scope) }}">
                            <strong>{{ trim($profile->first_name.' '.$profile->last_name) ?: ($profile->email ?: $profile->phone) }}</strong>
                            @if($profile->first_name || $profile->last_name)<span>{{ $profile->email }} {{ $profile->phone }}</span>@endif
                        </a>
                        @if($paid)
                            <form action="{{ route('marketing.customers.bulk-archive', $scope) }}" method="POST">
                                @csrf
                                <input type="hidden" name="profile_ids[]" value="{{ $profile->id }}">
                                <button name="action" value="{{ $archived ? 'restore' : 'archive' }}">{{ $archived ? 'Restore' : 'Archive' }}</button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p>{{ $filters['search'] ? 'No matching customers.' : ($archived ? 'No archived customers.' : 'No customers yet.') }}</p>
                @endforelse
            </section>
            {{ $customers->links() }}
        </main>
    </flux:main>
</x-layouts::app.sidebar>
