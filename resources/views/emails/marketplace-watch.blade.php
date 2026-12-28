@extends('emails.marketplace-letter', ['title' => ($test ? 'Test · ' : '').'Night Watch', 'eyebrow' => $date])
@section('body')
    <p>Yesterday compared with the day before · Eastern</p>
    <table role="presentation" width="100%" cellspacing="0">
        @foreach($lines as $label => $value)
            <tr><td style="padding:8px 0;border-bottom:1px solid #d3dfd7">{{ $label }}</td><td align="right" style="padding:8px 0;border-bottom:1px solid #d3dfd7"><strong>{{ $value }}</strong></td></tr>
        @endforeach
    </table>
    <p><a href="{{ $link }}" style="display:inline-block;border-radius:22px;padding:12px 20px;background:#123c32;color:white;text-decoration:none">Open Night Watch</a></p>
@endsection
