@if($shop && $pickup && $active && $enabled && $canChat)
    <select data-pickup-draft aria-label="Draft a pickup reply" autocomplete="off">
        <option value="">Quick reply…</option>
        <option value="Could we find a different time for pickup? Let me know what works for you. We’ll confirm the change together.">Change pickup time</option>
        <option value="I’m sorry, an item in your order is unavailable. Would you like to hear about alternatives? I’ll wait for your approval before making any changes.">Item unavailable</option>
        <option value="The market was canceled. I’m sorry about the change. Can we arrange another pickup, or would you prefer a refund?">Market canceled</option>
        <option value="Sorry we missed you at pickup. Are you still nearby, or would another time work better?">Missed pickup</option>
    </select>
@endif
