{{ \App\Services\Marketplace\MarketplaceMailBrand::name() }}
Your monthly ad report

{{ $report['product'] }} · {{ $report['shop'] }}
{{ $report['placement'] }} · {{ $report['starts'] }} to {{ $report['through'] }}
{{ ucfirst($report['metric']) }} goal {{ $report['target'] }} · actual {{ $report['actual'] ?? 'Unavailable' }}
Views {{ $report['views'] ?? 'Unavailable' }} · clicks {{ $report['clicks'] ?? 'Unavailable' }}
Click-through rate {{ $report['ctr'] !== null ? $report['ctr'].'%' : 'Unavailable' }}
Billed {{ '$'.number_format($report['charged']/100, 2) }}
Credits {{ $report['credits'] !== null ? '$'.number_format($report['credits']/100, 2) : 'Unavailable' }}
Attributed sales {{ $report['sales'] !== null ? '$'.number_format($report['sales']/100, 2) : 'Unavailable' }}

Open your private report
{{ $url }}
