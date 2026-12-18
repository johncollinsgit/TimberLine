<x-layouts::app.sidebar title="Inbox">
    <flux:main>
        @php
            $tenant = $site->tenant;
            $workspace = ['tenant' => $tenant->slug];
            $brand = $tenant->brandProfile?->display_name ?: $tenant->name;
        @endphp
        <main class="eb-inbox mx-auto max-w-5xl space-y-4 pb-8">
            @include('managed-website.catalog.nav')
            <header class="eb-inbox-head">
                <h1>Inbox</h1>
                @if($contact)
                    <a href="{{ route('managed-website.inbox.index', $workspace) }}">All messages</a>
                @else
                    <a href="{{ route('managed-website.quotes.index', $workspace) }}">View quotes</a>
                @endif
            </header>
            @if(session('status'))<p role="status" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</p>@endif
            @if($errors->any())<p role="alert" class="rounded-xl bg-amber-50 p-3 text-sm">{{ $errors->first() }}</p>@endif
            <details class="eb-inbox-filters" @if(!empty($filters['q']) || ($filters['kind'] ?? 'all') !== 'all' || ($filters['view'] ?? 'all') !== 'all') open @endif>
            <summary>Search and filter</summary>
            <form method="GET" action="{{ route('managed-website.inbox.index') }}" class="grid grid-cols-2 gap-2 sm:grid-cols-[minmax(0,1fr)_auto_auto_auto]">
                @if($contact)<input type="hidden" name="customer" value="{{ $contact->id }}">@endif
                <input type="hidden" name="tenant" value="{{ $tenant->slug }}">
                <input class="col-span-2 min-h-11 min-w-0 rounded-lg border border-zinc-300 px-3 sm:col-span-1" type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="150" aria-label="Search inbox" placeholder="Search messages or orders">
                <select class="min-h-11 min-w-0 rounded-lg border border-zinc-300 px-3 text-sm" name="kind" aria-label="Message type">
                    @foreach(['all'=>'All messages','inquiry'=>'Inquiries','quote'=>'Quotes'] + ($canViewOrders ? ['order'=>'Order updates'] : []) as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['kind'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <select class="min-h-11 min-w-0 rounded-lg border border-zinc-300 px-3 text-sm" name="view" aria-label="Inbox view">
                    @foreach(['all'=>'All activity','unread'=>'Unread','mine'=>'Assigned to me','unassigned'=>'Unassigned'] as $value=>$label)
                        <option value="{{ $value }}" @selected(($filters['view'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="col-span-2 min-h-11 rounded-lg bg-emerald-900 px-5 text-sm font-semibold text-white sm:col-span-1">Search</button>
            </form>
            </details>
            <section class="divide-y divide-zinc-200 rounded-2xl border border-zinc-200 bg-white text-zinc-900">
                @forelse($items as $item)
                    @php
                        $record = $item->record;
                        $order = $item->item_source === 'order';
                        $isQuote = !$order && $record->source === 'managed_website_quote';
                        $message = $order ? $record->snapshot : $record->payload;
                        $label = $order ? 'Order update' : ($isQuote ? 'Quote request' : 'Inquiry');
                        $name = $order ? ($message['order_number'] ?? 'Order') : ($record->submitter_name ?: $record->submitter_email);
                        $unread = $item->unread_count ?? 1;
                        $update = route('managed-website.inbox.update', ['source'=>$item->item_source, 'id'=>$item->item_id] + $workspace);
                        $history = $order ? [] : ($record->metadata['reply_history'] ?? []);
                        if (!$history && $isQuote && !empty($record->metadata['quote_response'])) $history[] = $record->metadata['quote_response'];
                    @endphp
                    <article class="min-w-0 space-y-3 break-words p-4 sm:p-5">
                        <div class="flex flex-wrap items-center gap-2 text-sm text-zinc-600">
                            @if($unread)<span class="rounded-md bg-emerald-50 px-2 py-1 font-semibold text-emerald-900">Unread</span>@endif
                            <span>{{ $label }}</span>
                            @if($order || $record->status !== 'submitted')<span>· {{ str($record->status)->headline() }}</span>@endif
                            <time class="sm:ml-auto">{{ ($order ? $record->created_at : $record->submitted_at)?->format('M j, Y g:i a') }}</time>
                        </div>
                        <div>
                            <h2 class="text-lg font-semibold">
                                @if($contact && !$order)
                                    <a href="{{ route('marketing.customers.show', [$contact] + $workspace) }}" class="underline underline-offset-4">{{ $name }}</a>
                                @else
                                    {{ $name }}
                                @endif
                            </h2>
                            @unless($order)<p class="text-sm text-zinc-600">{{ $record->submitter_email }} {{ $record->submitter_phone }}</p>@endunless
                            @if($contact && !$order)<p class="text-xs text-zinc-600">Matched by sender email</p>@endif
                            @if($isQuote)<p class="mt-2 font-medium">{{ $message['service_needed'] ?? $message['productSlug'] ?? '' }} {{ isset($message['quantity']) ? ' · Qty '.$message['quantity'] : '' }}</p>@endif
                            <p class="mt-2 whitespace-pre-line text-sm leading-6">{{ $message['message'] ?? $message['question'] ?? '' }}</p>
                        </div>
                        @if($canEdit)
                            <div class="flex flex-wrap items-center gap-2">
                                <details class="eb-inbox-assign">
                                    <summary>{{ $item->assigned_to ? 'Assigned to '.($members->firstWhere('id', $item->assigned_to)?->name ?? 'a team member') : 'Assign' }}</summary>
                                <form method="POST" action="{{ $update }}" class="grid w-full min-w-0 grid-cols-[minmax(0,1fr)_auto] gap-2 sm:w-auto sm:min-w-72">
                                    @csrf @method('PATCH')
                                    <select name="assigned_to" aria-label="Assign {{ $name }}" class="min-h-11 min-w-0 rounded-lg border border-zinc-300 px-3 text-sm">
                                        <option value="">Unassigned</option>
                                        @foreach($members as $member)
                                            @if(!$order || $member->pivot->role !== 'marketing_manager')
                                                <option value="{{ $member->id }}" @selected($member->id === (int) $item->assigned_to)>{{ $member->name }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                    <button class="min-h-11 rounded-lg border border-zinc-300 px-4 text-sm font-semibold">Save</button>
                                </form>
                                </details>
                                <form method="POST" action="{{ $update }}">
                                    @csrf @method('PATCH')
                                    <button name="read" value="{{ $unread ? 1 : 0 }}" class="min-h-11 px-2 text-sm font-semibold text-emerald-900">{{ $unread ? 'Mark read' : 'Mark unread' }}</button>
                                </form>
                                @if($order)<a class="inline-flex min-h-11 items-center rounded-lg bg-zinc-100 px-4 text-sm font-semibold" href="{{ route('managed-website.orders.show', ['order' => $record->website_order_id] + $workspace) }}">Review order</a>@endif
                            </div>
                        @endif
                        @if($history)
                            <details @if(!empty($filters['q'])) open @endif><summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold">Responses ({{ count($history) }})</summary>
                                @foreach($history as $reply)
                                    <div class="my-2 border-l-2 border-emerald-700 pl-3 text-sm"><strong>{{ $reply['subject'] }}</strong>
                                        <p class="whitespace-pre-line">{{ $reply['reply'] }}</p>
                                        <small>{{ $reply['responded_at'] ?? '' }}</small>
                                    </div>
                                @endforeach
                            </details>
                        @endif
                        @if($item->customerReplies?->isNotEmpty())
                            <details @if($unread || !empty($filters['q'])) open @endif>
                                <summary class="min-h-11 cursor-pointer py-3 text-sm font-semibold">Customer replies</summary>
                                @foreach($item->customerReplies->reverse() as $reply)
                                    <div class="my-2 border-l-2 border-emerald-700 pl-3 text-sm">
                                        <strong>{{ $reply->subject ?: 'Reply' }}</strong>
                                        <p class="whitespace-pre-line">{{ $reply->body }}</p>
                                        <small>{{ $reply->received_at?->format('M j, Y g:i a') }}</small>
                                    </div>
                                @endforeach
                            </details>
                        @endif
                        @if(!$canEdit)
                            <p class="text-sm text-zinc-600">Read-only inbox</p>
                        @endif
                        @if(!$order && $canEdit && $record->submitter_email)
                            @if(!empty($record->metadata['reply_pending']))
                                @php($pending = $record->metadata['reply_pending'])
                                @if($canReview && !empty($pending['started']) && !empty($pending['message_id']) && now()->subMinutes(5)->gte($pending['started']))
                                    <details>
                                        <summary class="eb-inbox-reply">Review delivery</summary>
                                        <p class="text-sm">Check this message ID with the email provider. Leave it pending if unsure.</p>
                                        <code class="block select-all break-all text-xs">{{ $pending['message_id'] }}</code>
                                        <form class="mt-2 grid gap-3 text-sm" method="POST" action="{{ route('managed-website.inbox.review', ['submission' => $record->id] + $workspace) }}">
                                            @csrf
                                            <input type="hidden" name="attempt" value="{{ $pending['attempt'] }}">
                                            <label>Provider result
                                                <select class="mt-1 min-h-11 w-full rounded-lg border border-zinc-300 px-2" name="outcome" required>
                                                    <option value="">Choose a result</option>
                                                    <option value="accepted">Accepted</option>
                                                    <option value="confirmed_not_accepted">Confirmed rejection</option>
                                                </select>
                                            </label>
                                            <label>Provider evidence<textarea class="mt-1 block w-full rounded-lg border border-zinc-300 p-3" name="evidence" required minlength="10" maxlength="500" rows="2"></textarea></label>
                                            <label class="flex min-h-11 items-center gap-2"><input type="checkbox" name="confirmed" value="1" required> I verified this result with the provider.</label>
                                            <button class="min-h-11 rounded-lg bg-emerald-900 px-5 font-semibold text-white sm:justify-self-start">Save without sending</button>
                                        </form>
                                    </details>
                                @else
                                    <p class="text-sm text-amber-800">Reply awaiting confirmation. Check with support before sending again.</p>
                                @endif
                            @elseif($canReply)
                                @php($recover = $errors->any() && old('reply_target') === $site->id.'-'.$record->id)
                                <details @if($recover) open @endif>
                                    <summary class="eb-inbox-reply">Reply by email</summary>
                                    <form class="mt-2 grid gap-3" method="POST" action="{{ route('managed-website.inbox.reply', ['submission' => $record->id] + $workspace) }}">
                                        @csrf
                                        <input type="hidden" name="attempt" value="{{ \Illuminate\Support\Str::uuid() }}">
                                        <label class="text-sm font-semibold">Subject<input name="subject" required maxlength="190" value="{{ $recover && is_string(old('subject')) ? old('subject') : $brand.' · '.($isQuote ? 'Your quote request' : 'Your question') }}" class="mt-1 block w-full rounded-lg border border-zinc-300 p-3 font-normal"></label>
                                        <label class="text-sm font-semibold">Message<textarea name="reply" required maxlength="5000" rows="4" class="mt-1 block w-full rounded-lg border border-zinc-300 p-3 font-normal">{{ $recover && is_string(old('reply')) ? old('reply') : '' }}</textarea></label>
                                        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="confirmed" value="1" required> Send to {{ $record->submitter_email }}</label>
                                        <button class="min-h-11 rounded-lg bg-emerald-900 px-5 text-sm font-semibold text-white sm:justify-self-start">Send reply</button>
                                    </form>
                                </details>
                            @elseif($connected && $isQuote)
                                <a class="text-sm font-semibold text-emerald-900" href="{{ route('managed-website.quotes.index', $workspace) }}">Reply from Quotes</a>
                            @else
                                <p class="text-sm text-zinc-600">Email replies are unavailable for this website.</p>
                            @endif
                        @endif
                    </article>
                @empty
                    <p class="p-6 text-center text-sm text-zinc-600">No messages in this view. <a class="font-semibold underline" href="{{ route('managed-website.inbox.index', $workspace) }}">Show all activity</a></p>
                @endforelse
            </section>
            {{ $items->links() }}
        </main>
    </flux:main>
</x-layouts::app.sidebar>
