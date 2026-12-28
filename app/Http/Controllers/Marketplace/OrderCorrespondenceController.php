<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\ConversationInbox;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\OrderCorrespondence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class OrderCorrespondenceController extends Controller
{
    public function __invoke(Request $request, int $orderId, int $makerId, MarketplaceAccess $access, OrderCorrespondence $service)
    {
        $actor = $access->identity($request);
        abort_unless($actor && ! $request->attributes->has('studio_maker'), 403);
        $shop = $request->routeIs('marketplace.public.maker.order-contact*');
        $context = $service->read($orderId, $makerId, $actor, $shop);
        $inbox = $request->boolean('inbox') && ! $request->boolean('inline');
        if ($inbox) {
            if ($request->isMethod('get') && ! $request->prefetch()) {
                $service->markInboxRead($actor, $context, $shop);
            }
            $directory = app(ConversationInbox::class);
            $context['desk'] = $shop ? $directory->shop($actor, $context['maker']) : $directory->member($actor);
        }
        $view = fn ($warning = null) => response()->view('marketplace.order-contact', $context + compact('warning'))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $inline = $request->boolean('inline');
        $thread = fn (array $state) => response()->view('marketplace.partials.order-thread', $state)
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
        if ($inline && $request->isMethod('get')) {
            return $thread($context);
        }
        if (! $request->isMethod('post')) {
            return $view();
        }
        // Keep free text, contact details and pickup codes out of session flash data.
        $rules = ['action' => 'required|in:message,allow,stop,contact,remove,note,call,email,collector', 'request_id' => 'required|uuid'];
        if ($request->input('action') === 'contact') {
            $rules += ['name' => 'required|string|max:90', 'phone' => ['nullable', 'string', 'max:30', 'regex:/^[+0-9 ().-]{7,30}$/D'],
                'email' => 'required_if:invite,1|nullable|email:rfc|max:254', 'permission' => 'accepted', 'invite' => 'sometimes|accepted', 'authorize_name' => 'sometimes|accepted'];
        }
        if (in_array($request->input('action'), ['message', 'call', 'email', 'note', 'collector'], true)) {
            $rules['body'] = 'required|string|max:1500';
        }
        if ($request->input('action') === 'collector') {
            $rules['recipient'] = 'required|uuid';
        }
        $input = Validator::make($request->post(), $rules);
        if ($input->fails()) {
            return $view($input->errors()->first())->setStatusCode(422);
        }
        $data = $input->validated();
        $service->append($orderId, $makerId, $actor, $shop, $data);

        if ($inline) {
            return $thread($service->read($orderId, $makerId, $actor, $shop));
        }

        return redirect()->route('marketplace.public.'.($shop ? 'maker' : 'account').'.order-contact', [$orderId, $makerId] + ($inbox ? ['inbox' => 1] : []))
            ->with('status', match ($data['action']) {
                'message', 'collector' => 'Message saved to this order and sent in the app.',
                'note', 'call', 'email' => 'Private note saved. Nothing was sent.',
                default => 'Order contact preferences updated.',
            });
    }

    public function pickup(Request $request, int $entry, MarketplaceAccess $access, OrderCorrespondence $service)
    {
        $actor = $access->identity($request);
        abort_unless($actor && ! $request->attributes->has('studio_maker'), 403);
        if ($request->isMethod('post')) {
            $validator = Validator::make($request->post(), ['action' => 'required|in:accept,message,leave',
                'request_id' => 'required|uuid', 'recipient' => 'required|uuid', 'body' => 'required_if:action,message|string|max:1500']);
            abort_if($validator->fails(), 422);
            $data = $validator->validated();
            $service->pickupChat($entry, $actor, $data);

            return $data['action'] === 'leave' ? redirect()->route('marketplace.public.account')
                : redirect()->route('marketplace.public.account.pickup-chat', $entry);
        }

        return response()->view('marketplace.pickup.contact', $service->pickupChat($entry, $actor))
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }
}
