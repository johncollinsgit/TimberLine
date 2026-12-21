<select name="reason" aria-label="Reason" required>
    <option value="">Select a reason</option>
    @foreach(\App\Models\Marketplace\ProductReview::REASONS as $key => $label)
        <option value="{{ $key }}">{{ $label }}</option>
    @endforeach
</select>
