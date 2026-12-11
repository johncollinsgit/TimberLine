@if(filled($leadTime))<p><strong>Maker’s estimate at checkout</strong> · {{ $leadTime }}</p>
@else<p class="fine-print">No preparation estimate was recorded at checkout.</p>@endif
