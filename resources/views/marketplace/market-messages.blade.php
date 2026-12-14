@extends('marketplace.layout')
@section('title', 'Messages · '.$market->name)
@push('head')
<style>
.event-mail{width:min(100% - 24px,840px);margin:16px auto 40px;color:#18392e;overflow-wrap:anywhere}
.event-mail h1{font-size:clamp(1.35rem,4vw,2rem);margin:6px 0 12px}
.event-mail nav,.event-mail .tools,.event-mail .compose-foot,.event-mail .bar{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.event-mail .bar,.event-mail .compose-foot{justify-content:space-between}
.event-mail :is(button,a,select){font:inherit;color:inherit;cursor:pointer}
.event-mail nav a,.event-mail select,.event-mail button{display:inline-flex;align-items:center;min-height:40px;border:1px solid #d2dfd8;border-radius:10px;text-decoration:none;background:white;padding:6px 12px}
.event-mail [aria-current=page],.event-mail .submit{color:white;background:#164735}
.event-mail form{margin:0}
.event-mail .compose,.event-mail article,.event-mail .pinned{padding:12px 15px;margin:10px 0;border:1px solid #d9e0db;border-radius:14px;background:#fff}
.event-mail :is(textarea,input,select){max-width:100%;font:inherit;box-sizing:border-box;min-width:0}
.event-mail textarea{width:100%;padding:8px 0;resize:vertical;border:none;min-height:66px}
.event-mail .tools button{min-height:36px;border:none;background:transparent;padding:4px;color:#365947}
.event-mail .tools,.event-mail small{font-size:.86rem}
.event-mail .tools button[aria-pressed=true]{font-weight:bold;background:#e3efe5}
.event-mail .pinned,.event-mail .mine{background:#ecf4ed}
.event-mail blockquote{margin:8px 0;padding:4px 10px;border-left:3px solid #72a082}
.event-mail .body{white-space:pre-wrap;margin:6px 0}
.event-mail .bar input{flex:1;padding:8px;border:1px solid #bdccc3;background:white;border-radius:10px}
.event-mail :is(nav,select){max-width:100%}
</style>
@endpush
@section('content')
@php
    $base=route('marketplace.public.organizer.messages',$market->id);
    $here=$base.'?channel='.$channel;
    $send=route('marketplace.public.organizer.messages.send',[$market->id,'channel'=>$channel]);
@endphp
<div class="event-mail">
<a href="{{ $team ? route('marketplace.public.organizer.dashboard') : route('marketplace.public.account') }}">{{ $team ? 'Market Desk' : 'My account' }}</a>
<h1>{{ $market->name }}</h1>
<nav aria-label="Event conversations">
@foreach(array_intersect_key($channels,['team'=>true,'vendors'=>true]) as $key=>$label)
<a href="{{ $base }}?channel={{ $key }}" @if($channel===$key) aria-current="page" @endif>{{ $label }} @if($unread->has($key)) · New @endif</a>
@endforeach
@if(count($channels)>($team?2:1))
<form method="get" action="{{ $base }}" class="tools">
<select name="channel" aria-label="Private conversations" required>
<option value="">Private messages</option>
@foreach($channels as $key=>$label)
@if(str_starts_with($key,'shop_'))<option value="{{ $key }}" @selected($channel===$key)>{{ $label }}{{ $unread->has($key)?' · New':'' }}</option>@endif
@endforeach
</select>
<button>Open</button>
</form>
@endif
</nav>
<p>{{ match($channel){'team'=>'Only approved organizers can read this conversation.', 'vendors'=>'Visible to organizers and all confirmed shops.',default=>'Private to the organizers and this shop.'} }}</p>
@foreach($pins as $pin)
<aside class="pinned"><strong>Pinned · {{ $pin->payload['name'] }}</strong><div class="body">{{ $pin->payload['body'] }}</div>
@if($pin->payload['attachment'])<a href="{{ route('marketplace.public.organizer.messages.file',[$market->id,$pin->id,'channel'=>$channel]) }}">Download attachment</a>@endif</aside>
@endforeach
@if($open)
<form class="compose" id="compose" method="post" action="{{ $send }}" enctype="multipart/form-data">@csrf
<input type="hidden" name="action" value="send"><input type="hidden" name="nonce" value="{{ Str::uuid() }}">
@if($reply)
<input type="hidden" name="reply" value="{{ $reply->id }}">
<blockquote>{{ $reply->payload['name'] }} · {{ Str::limit($reply->payload['body'],100) }} <a href="{{ $here }}">Cancel reply</a></blockquote>
@endif
<label for="new-body"><strong>{{ $name }}</strong> · {{ $channels[$channel] }}</label>
<textarea id="new-body" name="body" maxlength="3000" rows="2" placeholder="Write a message…" required>{{ old('body') }}</textarea>
<div class="compose-foot"><label><small>JPG, PNG or PDF · 4 MB</small><br><input type="file" name="attachment" accept="image/png,image/jpeg,application/pdf"></label>
<button class="submit">Send</button></div>
</form>
@else<p>Event closed · Read only</p>@endif
<form class="bar" method="get" action="{{ $base }}"><input type="hidden" name="channel" value="{{ $channel }}"><input type="search" name="q" aria-label="Search recent messages" placeholder="Search 40 messages at a time" value="{{ $query }}" maxlength="100"><button>Search</button>
@if($query || request('before'))<a href="{{ $here }}">Latest</a>@endif</form>
@if($latest && $latest>$last && !$query && !request('before'))
<form class="bar" method="post" action="{{ $send }}">@csrf<input type="hidden" name="entry" value="{{ $latest }}"><button name="action" value="read">Mark as read</button></form>
@endif
@forelse($rows as $row)
@php($post=$row->payload)
<article @class(['mine'=>$post['author']===$identity->id])>
<div class="bar"><strong>{{ $post['name'] }}{{ $post['team']?' · Organizer':'' }}</strong><small>{{ $row->created_at->timezone('America/New_York')->format('M j · g:i A T') }}{{ $row->id>$last?' · New':'' }}</small></div>
@if($parent=$references->get($post['reply']))<blockquote>{{ $parent->payload['name'] }} · {{ Str::limit($parent->payload['body'],100) }}</blockquote>@endif
<div class="body">{{ $post['body'] }}</div>
@if($post['attachment'])<a href="{{ route('marketplace.public.organizer.messages.file',[$market->id,$row->id,'channel'=>$channel]) }}">Download {{ strtoupper($post['attachment']['type']) }}</a>@endif
<div class="tools">
@if($open)
<a href="{{ $here }}&amp;reply={{ $row->id }}#compose">Reply</a>
<form class="tools" method="post" action="{{ $send }}">@csrf<input type="hidden" name="action" value="react"><input type="hidden" name="entry" value="{{ $row->id }}">
@foreach($reactions as $reaction)<button name="reaction" value="{{ $reaction }}" aria-pressed="{{ ($row->result[$identity->id]??null)===$reaction?'true':'false' }}">{{ $reaction }} {{ array_count_values($row->result??[])[$reaction]??'' }}</button>@endforeach
</form>
@endif
<form class="tools" method="post" action="{{ $send }}">@csrf<input type="hidden" name="entry" value="{{ $row->id }}">
@if($team && $open)<button name="action" value="pin">{{ $row->status==='pinned'?'Unpin':'Pin' }}</button>@endif
@if($post['author']!==$identity->id)<button name="action" value="report">Report</button>@endif
</form>
</div>
</article>
@empty<p>{{ $query?'No matches on this page.':'No messages yet.' }}</p>@endforelse
@if($older)<a href="{{ $here }}&amp;before={{ $older }}&amp;q={{ urlencode($query) }}">Earlier messages</a>@endif
</div>
@endsection
