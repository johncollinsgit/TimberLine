@if(!empty($shipBy))<p><strong>Estimated ship date</strong> · <time datetime="{{ $shipBy->toDateString() }}">{{ $shipBy->format('D, M j') }}</time></p>
@elseif(filled($leadTime))<p><strong>Maker’s estimate at checkout</strong> · {{ $leadTime }}</p>
@else<p class="fine-print">No preparation estimate was recorded at checkout.</p>@endif
