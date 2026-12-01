<p>A QuickBooks draft is ready for review. It has not been emailed to the fundraiser.</p>

<p><strong>{{ $package->package_reference }}</strong><br>
Payer: {{ $package->payer_name }} ({{ $package->payer_email }})<br>
Total: ${{ number_format($package->total_cents / 100, 2) }}</p>

<p><a href="{{ $draftUrl }}">Open the draft in QuickBooks</a></p>

<p>Review the order lines, purchased shipping labels, payment options, and card surcharge before using Send in the Fundraising desk.</p>

<ul>
@foreach($package->invoice_lines as $line)
    <li>{{ $line['description'] }}: ${{ number_format(($line['amount_cents'] ?? 0) / 100, 2) }}</li>
@endforeach
</ul>
