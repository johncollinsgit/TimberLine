@extends('marketplace.management-layout', ['consoleRole'=>'operator','consoleContext'=>'Everbranch','consoleTitle'=>'Series & coordinators','consoleTab'=>'markets','consoleBase'=>route('marketplace.operator.index')])
@section('title','Series & coordinators')
@include('marketplace.series.styles')
@section('content')
<div class="mm-series">
    <div class="series-line">
        <h1>Series &amp; coordinators</h1>
        <a class="series-action" href="{{ route('marketplace.operator.index',['tab'=>'markets']) }}">Market dates</a>
    </div>
    <div class="series-grid">
        <div class="series-stack">
            <section class="series-box">
                <h2>Assign a coordinator</h2>
                <form method="post">
                    @csrf
                    <label>Marketplace email<input type="email" name="email" required autocomplete="off" placeholder="coordinator@example.com" value="{{ old('email') }}"></label>
                    <label>Access
                        <select name="scope" required>
                            <option value="">Choose access</option>
                            @foreach(['organization'=>'Organization · all series', 'series'=>'One series', 'date'=>'One date'] as $scope => $label)
                                @if($labels[$scope]->isNotEmpty())
                                    <optgroup label="{{ $label }}">
                                        @foreach($labels[$scope] as $id => $name)
                                            <option value="{{ $scope }}:{{ $id }}" @selected(old('scope')===$scope.':'.$id)>{{ $name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>
                    </label>
                    <small>Organizations and series include future dates.</small>
                    <label class="series-check"><input type="checkbox" name="cancel" value="1">Allow event cancellation</label>
                    <button name="action" value="grant">Save access</button>
                </form>
            </section>
            @if($grants->isNotEmpty())
                <section class="series-box">
                    <h2>Coordinators</h2>
                    @foreach($grants as $grant)
                        @php([$scope, $id] = explode(':', $grant->payload['scope']))
                        <div class="series-person">
                            <strong>{{ $members[$grant->subject_id]->email ?? 'Inactive account' }}</strong>
                            <p>{{ ucfirst($scope) }} · {{ $labels[$scope][$id] ?? 'Past date #'.$id }}</p>
                            <p>{{ $grant->payload['cancel'] ? 'Can cancel' : 'No cancellation permission' }}</p>
                            <form method="post" class="series-line">
                                @csrf
                                <input type="hidden" name="grant" value="{{ $grant->id }}">
                                <input type="hidden" name="cancel" value="{{ $grant->payload['cancel'] ? '0' : '1' }}">
                                <button name="action" value="permission" class="secondary">{{ $grant->payload['cancel'] ? 'Remove cancellation' : 'Allow cancellation' }}</button>
                                <button name="action" value="revoke" class="secondary">Remove access</button>
                            </form>
                        </div>
                    @endforeach
                    <small>Each change applies only to the selected scope. Separate date approvals stay in place.</small>
                </section>
            @endif
        </div>
        <div class="series-stack">
            <section class="series-box">
                <h2>Organization</h2>
                <form method="post">
                    @csrf
                    <label>Organization name<input name="name" required maxlength="100" placeholder="Travelers Rest Farmers Market"></label>
                    <button name="action" value="organization" class="secondary">Add organization</button>
                </form>
            </section>
            @if($organizations->isNotEmpty())
                <section class="series-box">
                    <h2>New series</h2>
                    <form method="post">
                        @csrf
                        <label>Organization<select name="organization" required>
                            @foreach($organizations as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                        </select></label>
                        <label>Series name<input name="name" required maxlength="100" placeholder="Saturday market"></label>
                        <button name="action" value="series" class="secondary">Add series</button>
                    </form>
                </section>
            @endif
            @if($series->isNotEmpty())
                <section class="series-box">
                    <h2>Add market dates</h2>
                    @if($dates->diffKeys($linked)->isNotEmpty())
                        <form method="post">
                            @csrf
                            <label>Series<select name="series" required>
                                @foreach($series as $id=>$name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                            </select></label>
                            <div class="series-list">
                                @foreach($dates->diffKeys($linked) as $id=>$name)
                                    <label class="series-check"><input name="dates[]" type="checkbox" value="{{ $id }}">{{ $name }}</label>
                                @endforeach
                            </div>
                            <small>Selected dates inherit the team and settings for this series.</small>
                            <button name="action" value="attach">Add selected dates</button>
                        </form>
                    @else
                        <a class="series-action" href="{{ route('marketplace.operator.index',['tab'=>'markets']) }}#market-dates">Create a market date</a>
                    @endif
                    @foreach($series as $id=>$name)
                        <strong>{{ $name }}</strong>
                        <div class="series-list">
                            @forelse($dates->intersectByKeys($linked->filter(fn ($item) => $item == $id)) as $date)
                                <p>{{ $date }}</p>
                            @empty
                                <small>No upcoming dates</small>
                            @endforelse
                        </div>
                    @endforeach
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
