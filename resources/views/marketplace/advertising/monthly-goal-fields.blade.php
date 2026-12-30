<div class="ad-numbers">
    <label>Goal
        <select name="metric">
            <option value="views">Ad views</option>
            <option value="clicks" @selected(old('metric', $planData['metric'] ?? '') === 'clicks')>Product clicks</option>
        </select>
    </label>
    <label>Monthly target
        <input name="goal" type="number" min="1" max="1000000" required value="{{ old('goal', $planData['goal'] ?? '') }}">
    </label>
    <label>Monthly budget ($)
        <input name="budget" type="number" inputmode="decimal" min="{{ $minimum/100 }}" max="1000" step=".01" aria-describedby="ad-budget-help" required value="{{ old('budget', ($planData['budget_cents'] ?? $minimum)/100) }}">
    </label>
</div>
<p id="ad-budget-help" class="ad-help">The price is fixed. Your budget sets the most this plan can charge.</p>
