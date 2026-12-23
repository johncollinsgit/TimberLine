@if(isset($receipt['pickup_place']) && in_array($receipt['kind'], ['paid', 'ready'], true))
    @php($place = $receipt['pickup_place'])
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 12px;table-layout:fixed">
        <tr><td bgcolor="#edf1e8" style="padding:12px 14px;border-radius:10px;overflow-wrap:anywhere;color:#243e31;font:15px/1.45 Arial,Helvetica,sans-serif">
            <strong style="font-size:16px">{{ $place['name'] }}</strong>
            @if(filled($place['when'] ?? null))<br>{{ $place['when'] }}@endif
            <br>{{ $place['address'] }}
        </td></tr>
    </table>
@endif
