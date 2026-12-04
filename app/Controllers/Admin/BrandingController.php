<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\Branding;

/**
 * Admin → Branding: lets an institution replace the default Akademus
 * favicon with its own icon, or go back to the default.
 */
class BrandingController extends BaseController
{
    public function index()
    {
        $custom = Branding::customFavicon();

        return view('admin/branding/index', [
            'activeAdmin'   => 'branding',
            'faviconUrl'    => Branding::faviconUrl(),
            'defaultUrl'    => base_url(Branding::DEFAULT_FAVICON),
            'hasCustom'     => $custom !== null,
            'customName'    => $custom['original_name'] ?? null,
            'customUpdated' => $custom['updated_at'] ?? null,
        ]);
    }

    public function uploadFavicon()
    {
        $rules = [
            'favicon' => [
                'label' => 'Icon',
                'rules' => 'uploaded[favicon]|max_size[favicon,2048]|ext_in[favicon,png,jpg,jpeg,webp]|mime_in[favicon,image/png,image/jpeg,image/webp]|is_image[favicon]',
            ],
        ];

        if (! $this->validate($rules)) {
            return redirect()->to('/admin/branding')->with('errors', $this->validator->getErrors());
        }

        $file = $this->request->getFile('favicon');

        if ($file === null || ! $file->isValid()) {
            return redirect()->to('/admin/branding')->with('errors', ['The upload did not complete. Please try again.']);
        }

        $result = Branding::saveFavicon($file, (int) auth()->id());

        if (! $result['ok']) {
            return redirect()->to('/admin/branding')->with('errors', [$result['error']]);
        }

        return redirect()->to('/admin/branding')->with('message', 'Logo updated. Browser tabs may need a refresh to show the new icon.');
    }

    public function resetFavicon()
    {
        Branding::resetFavicon((int) auth()->id());

        return redirect()->to('/admin/branding')->with('message', 'Logo reset to the Akademus default.');
    }
}
