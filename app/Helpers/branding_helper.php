<?php

use App\Libraries\Branding;

if (! function_exists('brand_logo_url')) {
    /**
     * The institution's uploaded logo (Admin → Branding), or $default — the
     * page's own Akademus image, relative to public/ — when none is set.
     */
    function brand_logo_url(string $default): string
    {
        try {
            $custom = Branding::customLogoUrl();
        } catch (Throwable $e) {
            $custom = null;
        }

        return $custom ?? base_url($default);
    }
}

if (! function_exists('brand_logo_is_custom')) {
    function brand_logo_is_custom(): bool
    {
        try {
            return Branding::customLogoUrl() !== null;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (! function_exists('favicon_tags')) {
    /**
     * <link> tags for the browser tab / home-screen icon: the institution's
     * uploaded icon if an admin set one (Admin → Branding), otherwise the
     * bundled Akademus logo. Put it inside <head> of every standalone page.
     */
    function favicon_tags(): string
    {
        try {
            $url  = Branding::faviconUrl();
            $mime = Branding::faviconMime();
        } catch (Throwable $e) {
            $url  = base_url(Branding::DEFAULT_FAVICON);
            $mime = 'image/png';
        }

        $url = esc($url, 'attr');

        return '<link rel="icon" type="' . esc($mime, 'attr') . '" href="' . $url . '">' . "\n"
            . '    <link rel="apple-touch-icon" href="' . $url . '">';
    }
}
