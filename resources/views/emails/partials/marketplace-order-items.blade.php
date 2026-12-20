@if($items)
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;border-collapse:collapse">
        @foreach($items as $item)
            @php($detail = \App\Mail\MarketplaceOrderUpdateMail::itemDetails($item))
            <tr>
                <td style="padding:13px 0;border-top:1px solid #dfdfce">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed">
                        <tr>
                            @if($detail['image'])
                                <td width="80" valign="top" style="width:80px">
                                    <img src="{{ $detail['image'] }}" alt="" width="68" height="68" style="display:block;width:68px;height:68px;border:0;border-radius:8px;object-fit:cover;background-color:#efece0">
                                </td>
                            @endif
                            <td valign="middle" style="overflow-wrap:anywhere;word-break:break-word;font:16px/1.35 Arial,Helvetica,sans-serif;color:#19382b">
                                @if($detail['url'])
                                    <a clicktracking="off" href="{{ $detail['url'] }}" style="color:#19382b;font-weight:bold;text-decoration:underline">{{ $detail['title'] }}</a>
                                @else
                                    <strong>{{ $detail['title'] }}</strong>
                                @endif
                                @if($detail['maker'] !== '')
                                    <div style="margin-top:1px;font-size:14px;color:#52634f">{{ $detail['maker'] }}</div>
                                @endif
                                @if($detail['quantity'] === null && $detail['unit'] !== null)
                                    <div style="margin-top:4px;font-weight:bold">{{ $detail['unit'] }}</div>
                                @elseif($detail['quantity'] > 0)
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed">
                                        <tr>
                                            <td style="padding-top:4px;color:#435b4b;font:14px/1.4 Arial,Helvetica,sans-serif">
                                                @if($detail['unit'] !== null){{ $detail['quantity'] }} × {{ $detail['unit'] }}@else{{ 'Qty '.$detail['quantity'] }}@endif
                                            </td>
                                            @if($detail['total'] !== null)
                                                <td align="right" style="padding-top:4px;color:#19382b;font:bold 16px/1.25 Arial,Helvetica,sans-serif">{{ $detail['total'] }}</td>
                                            @endif
                                        </tr>
                                    </table>
                                @endif
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        @endforeach
    </table>
@endif
