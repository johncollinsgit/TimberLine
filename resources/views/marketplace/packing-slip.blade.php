<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Packing slip &middot; {{ $number }} &middot; Box {{ $boxNumber }}</title>
    <style>
        *{box-sizing:border-box}
        body{background:#f4f5f1;color:#1b382b;font:15px/1.45 system-ui,sans-serif;margin:auto;padding:16px;max-width:520px;overflow-wrap:anywhere}
        main{background:white;border:1px solid #dae3d8;border-radius:10px;padding:20px}
        button{font:inherit;font-weight:650;color:white;background:#1b412f;border:none;padding:12px;border-radius:8px;width:100%;margin:0 0 12px}
        h1{font-size:20px;margin:5px 0}p{margin:0}address{font-style:normal;margin:14px 0}
        header{border-bottom:2px solid;padding-bottom:12px}table{width:100%;border-collapse:collapse}
        th,td{text-align:left;padding:6px 0;border-bottom:1px solid #aaa}
        :is(td,th):last-child{text-align:right;width:20%}tr{break-inside:avoid}th,small{font-size:12px;text-transform:uppercase;letter-spacing:.07em}
        @page{margin:0.18in}
        @media print{body{padding:0;background:white;color:black;max-width:none;font-size:10pt}main{border:0;padding:0}button{display:none}header,address{break-inside:avoid}}
    </style>
</head>
<body>
    <button type="button" onclick="window.print()">Print packing slip</button>
    <main>
        <header>
            <small>Markets &amp; Makers &middot; Packing slip @if($test)&middot; TEST @endif</small>
            <h1>{{ $makerName }}</h1>
            <p>Order {{ $number }} &middot; Box {{ $boxNumber }} of {{ $count }}</p>
        </header>
        <address>
            <small>Ship to</small><br>
            <strong>{{ $destination['name'] }}</strong><br>
            {{ $destination['street1'] }}<br>
            @if(filled($destination['street2'] ?? null)){{ $destination['street2'] }}<br>@endif
            {{ $destination['city'] }}, {{ $destination['state'] }} {{ $destination['zip'] }}<br>
            {{ $destination['country'] }}
        </address>
        <table>
            <thead><tr><th scope="col">In this box</th><th scope="col">Qty</th></tr></thead>
            <tbody>@foreach($items as $item)<tr><td>{{ $item['name'] }}</td><td>{{ $item['quantity'] }}</td></tr>@endforeach</tbody>
        </table>
    </main>
</body>
</html>
