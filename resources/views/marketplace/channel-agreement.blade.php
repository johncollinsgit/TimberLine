@extends('marketplace.layout')
@section('title', 'Merchant data agreement')
@section('content')
<article class="page-shell narrow shopping-policy">
    <nav aria-label="Agreement resources">
        <a class="text-link" href="{{ route('marketplace.public.channel.agreement', ['download'=>1]) }}" download>Save a copy</a>
        &nbsp; · &nbsp;
        <a class="text-link" href="{{ route('marketplace.public.policy', 'privacy') }}#shopify">Privacy notice</a>
    </nav>
    {!! \Illuminate\Support\Str::markdown($document, ['html_input'=>'strip', 'allow_unsafe_links'=>false]) !!}
</article>
<style>
    .shopping-policy table{width:100%;border-collapse:collapse;font-size:.94rem;line-height:1.5}
    .shopping-policy :is(td,th){padding:.75rem .6rem;vertical-align:top;text-align:left;border-bottom:1px solid #d4ded8}
    .shopping-policy th{background:#edf4ef}
    .shopping-policy td:first-child{font-weight:650}
    @media(max-width:620px){
        .shopping-policy :is(table,tbody,tr,td){display:block}
        .shopping-policy thead{position:absolute;clip-path:inset(50%);width:1px;height:1px;overflow:hidden}
        .shopping-policy td{padding:.25rem 0;border:none}
        .shopping-policy tr{padding:.75rem 0;border-top:1px solid #d4ded8}
    }
</style>
@endsection
