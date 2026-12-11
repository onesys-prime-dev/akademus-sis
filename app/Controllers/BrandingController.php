<?php

namespace App\Controllers;

use App\Libraries\Branding;

/**
 * Public (no login) — the favicon has to show on the login page too.
 * Serves the admin-uploaded icon from branding_assets, or redirects to the
 * bundled Akademus default when none is set.
 */
class BrandingController extends BaseController
{
    public function favicon()
    {
        $icon = Branding::customFavicon();

        if ($icon === null) {
            return redirect()->to(base_url(Branding::DEFAULT_FAVICON));
        }

        // faviconUrl() adds ?v=<last change>, so a versioned request can be
        // cached for good; an unversioned one is kept short.
        $cache = $this->request->getGet('v') !== null
            ? 'public, max-age=31536000, immutable'
            : 'public, max-age=300';

        return $this->response
            ->setHeader('Content-Type', $icon['mime'])
            ->setHeader('Cache-Control', $cache)
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($icon['data']);
    }
}
