<?php

namespace App\Support\Auth;

class AuthTenantPresentation
{
    /**
     * @return array{
     *   variant:string,
     *   photo_path:string,
     *   app_name:string,
     *   tenant_label:string,
     *   portal_name:string,
     *   hero_title:string,
     *   hero_subtitle:string,
     *   hero_tagline:string,
     *   login_eyebrow:string,
     *   login_title:string,
     *   login_subtitle:string
     * }
     */
    public static function fromContext(AuthTenantContext $context): array
    {
        $portalName = (string) config('tenancy.auth.portal_name', config('everbranch.product_name', 'Everbranch'));

        // Public Everbranch login is product-branded even when legacy host
        // resolution remembers the flagship tenant. This changes copy only;
        // the resolved authentication intent and authorization stay intact.
        $publicHost = strtolower(trim((string) config('tenancy.domains.canonical.public_host')));
        if ($context->classification === AuthTenantContext::NONE
            || ($publicHost !== '' && strtolower((string) $context->host) === $publicHost)) {
            return [
                'variant' => AuthTenantContext::NONE,
                'photo_path' => 'trajectory-brand/photos/ridgeline.webp',
                'app_name' => $portalName,
                'tenant_label' => $portalName,
                'portal_name' => $portalName,
                'hero_title' => 'A clearer day starts here.',
                'hero_subtitle' => 'Your team, your work, and your next step. Everything you need to keep business moving, together in Everbranch.',
                'hero_tagline' => $portalName,
                'login_eyebrow' => 'Sign in',
                'login_title' => 'Welcome back',
                'login_subtitle' => 'Sign in to continue to your '.$portalName.' workspace.',
            ];
        }

        $tenantName = trim((string) ($context->tenant?->name ?? ''));
        $resolvedTenantName = $tenantName !== ''
            ? $tenantName
            : (string) config('tenancy.auth.fallback_tenant_label', config('everbranch.flagship_tenant_name', 'Modern Forestry'));

        $slug = (string) $context->tenant?->slug;
        $landscapes = [
            'trajectory-brand/photos/ridgeline.webp',
            'campus-facilities/campus-media/trail.jpg',
            'images/rentals/coastal-dunes.jpg',
            'campus-facilities/campus-media/boardwalk.jpg',
            'campus-facilities/campus-media/winter.jpg',
        ];
        $workspacePhoto = 'brand/workspace-photos/'.$slug.'.webp';
        $photo = preg_match('/^[a-z0-9-]+$/D', $slug) && is_file(public_path($workspacePhoto))
            ? $workspacePhoto
            : $landscapes[crc32($slug) % count($landscapes)];

        if ($context->classification === AuthTenantContext::GENERIC) {
            return [
                'variant' => AuthTenantContext::GENERIC,
                'photo_path' => $photo,
                'app_name' => $resolvedTenantName.' '.$portalName,
                'tenant_label' => $resolvedTenantName,
                'portal_name' => $portalName,
                'hero_title' => 'A clearer day starts here.',
                'hero_subtitle' => 'Your team, your work, and your next step. Everything you need to keep business moving, together in Everbranch.',
                'hero_tagline' => 'Everbranch by Evergrove Software',
                'login_eyebrow' => 'Sign in',
                'login_title' => 'Welcome back',
                'login_subtitle' => 'Sign in to continue to your '.$portalName.' workspace.',
            ];
        }

        // Preserve the richer flagship/default Modern Forestry experience.
        return [
            'photo_path' => $photo,
            'variant' => $context->classification === AuthTenantContext::FLAGSHIP
            ? AuthTenantContext::FLAGSHIP
                : AuthTenantContext::NONE,
            'app_name' => $resolvedTenantName.' '.$portalName,
            'tenant_label' => $resolvedTenantName,
            'portal_name' => $portalName,
            'hero_title' => 'Production, shipping, and wholesale in one place.',
            'hero_subtitle' => 'Track orders, inventory, fulfillment, and customer growth from one place built for real operations.',
            'hero_tagline' => 'Operations Console',
            'login_eyebrow' => 'Sign in',
            'login_title' => 'Welcome back',
            'login_subtitle' => 'Sign in to continue to your '.$portalName.' workspace.',
        ];
    }
}
