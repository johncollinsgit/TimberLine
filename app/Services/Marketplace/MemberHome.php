<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/** A browser choice is only a hint. Rebuild the authorized destinations on each request. */
final readonly class MemberHome
{
    public Collection $shops;

    public bool $organizes;

    public string $role;

    public ?Maker $shop;

    public string $url;

    public string $label;

    public bool $setup;

    public bool $needsChoice;

    public string $homeLink;

    private string $cookie;

    private ?Maker $chosenShop;

    public function __construct(Request $request, Identity $member, bool $withPhotos = false)
    {
        // Laravel authenticates and encrypts each cookie against its name. Keep account IDs private.
        $scope = $request->getHost().'|'.$member->id;
        $this->cookie = 'mm_home_'.substr(hash_hmac('sha256', $scope, config('app.key')), 0, 24);
        $choice = $request->cookie($this->cookie);
        [$role, $id] = array_pad(explode(':', is_string($choice) ? $choice : '', 2), 2, '');
        $this->shops = app(MakerWorkspaces::class)->owned($member, $withPhotos);
        $this->organizes = $member->organizesMarkets();
        $this->chosenShop = ctype_digit($id) ? $this->shops->find((int) $id) : null;
        $this->shop = $this->chosenShop ?? ($this->shops->count() === 1 ? $this->shops->first() : null);
        $fallback = $member->returningRole($this->shops->isNotEmpty(), $this->organizes);
        $this->setup = $this->shops->isEmpty() && $fallback === 'maker';
        $remembered = match (true) {
            $role === 'customer', $role === 'market' && $this->organizes,
            $role === 'maker' && $this->chosenShop => $role,
            $role === 'setup' && ($this->setup || $this->shops->count() === 1) => 'maker',
            default => null,
        };
        $this->role = $remembered ?? $fallback;
        $this->needsChoice = $remembered === null && $this->canSwitch();
        $this->url = $this->destination($this->role, $this->shop);
        // Only an explicit visit to Home should offer a choice. Preserve deep links and sign-in returns.
        $this->homeLink = $this->needsChoice ? route('marketplace.public.account.home', ['first' => 1]) : $this->url;
        $this->label = match ($this->role) {
            'maker' => $this->shop?->name ?? ($this->shops->isEmpty() ? 'Finish my shop' : 'Choose a shop'),
            'market' => 'Organizer',
            default => 'Shopper',
        };
    }

    /** Shared by the header, menus and sidebars of this response only. */
    public static function current(): ?self
    {
        $request = request();
        if (! $request->routeIs('marketplace.public.*') || ! $request->hasSession()
            || ! $request->session()->has('marketplace_identity') || $request->attributes->has('studio_maker')
            || $request->boolean('visitor')) {
            return null;
        }
        if (! $request->attributes->has(self::class)) {
            $member = app(MarketplaceAccess::class)->identity($request);
            $request->attributes->set(self::class, $member ? new self($request, $member) : null);
        }

        return $request->attributes->get(self::class);
    }

    public function canSwitch(): bool
    {
        return $this->organizes || $this->shops->isNotEmpty() || $this->setup;
    }

    public function switchTo(Request $request, string $role, ?int $id): RedirectResponse
    {
        // Keep only a prior explicit shop choice when switching roles. A single-shop default can change.
        $shop = $role === 'maker' ? $this->shops->find($id) : $this->chosenShop;
        abort_if(($role === 'setup' && ! $this->setup) || ($role === 'maker' && ! $shop) || ($role === 'market' && ! $this->organizes), 403);

        // Never inherit a staff cookie's domain, or persist a user-supplied destination.
        $cookie = Cookie::create($this->cookie, $role.':'.$shop?->id, now()->addYear(),
            secure: $request->isSecure() || app()->isProduction());

        return redirect()->to($this->destination($role, $shop), 303)->withCookie($cookie);
    }

    private function destination(string $role, ?Maker $shop): string
    {
        return match ($role) {
            'setup' => route('marketplace.public.sell'),
            'maker' => app(MakerWorkspaces::class)->home($this->shops, $shop),
            'market' => route('marketplace.public.organizer.dashboard'),
            'customer' => route('marketplace.public.stories'),
        };
    }
}
