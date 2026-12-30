@php
    $money = static fn ($value) => $value !== null ? '$'.number_format($value / 100, 2) : 'Unavailable';
    $rows = [
        ucfirst($report['metric']).' goal' => ($report['actual'] ?? 'Unavailable').' / '.number_format($report['target']),
        'Views' => $report['views'] ?? 'Unavailable',
        'Product clicks' => $report['clicks'] ?? 'Unavailable',
        'Click-through rate' => $report['ctr'] !== null ? $report['ctr'].'%' : 'Unavailable',
        'Charged' => $money($report['charged']),
        'Refunds' => $money($report['credits']),
        'Sales traced to this ad' => $report['sales'] !== null ? $money($report['sales']) : 'No sales data',
    ];
@endphp
<table width="100%" cellpadding="0" cellspacing="0" aria-label="Advertising results" style="margin-bottom:18px">
    @foreach($rows as $label => $value)
        <tr>
            <th scope="row" style="padding:8px 6px;text-align:left;font-weight:600;border-bottom:1px solid #dedfd7">{{ $label }}</th>
            <td style="padding:8px 6px;text-align:right;border-bottom:1px solid #dedfd7">{{ $value }}</td>
        </tr>
    @endforeach
</table>
