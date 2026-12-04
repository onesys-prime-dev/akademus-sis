<?php

namespace App\Libraries;

use App\Models\AuditLogModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use Throwable;

/**
 * Institution branding — currently the browser favicon.
 *
 * The bundled Akademus logo is the default. An admin can upload their own
 * institution's icon (Admin\BrandingController); it's normalized to a
 * square PNG and stored in branding_assets, then served by
 * BrandingController::favicon(). Resetting deletes the row, which brings
 * the default back.
 *
 * faviconUrl() runs on every page render, so the "is there a custom one,
 * and which version" lookup is cached and every failure (DB down, table not
 * migrated yet) falls back to the default instead of breaking the page.
 */
class Branding
{
    public const DEFAULT_FAVICON = 'assets/images/logos/akademus.png';

    /** Uploaded icons are re-encoded to a PNG of this size (px, square). */
    public const FAVICON_SIZE = 192;

    private const CACHE_KEY = 'branding_favicon_version';
    private const TABLE     = 'branding_assets';
    private const KEY       = 'favicon';

    /** URL to put in <link rel="icon">, versioned so browsers pick up changes. */
    public static function faviconUrl(): string
    {
        $version = self::customFaviconVersion();

        if ($version !== null) {
            return site_url('branding/favicon') . '?v=' . $version;
        }

        $path = FCPATH . self::DEFAULT_FAVICON;

        return base_url(self::DEFAULT_FAVICON) . (is_file($path) ? '?v=' . filemtime($path) : '');
    }

    /** MIME type to declare alongside faviconUrl(). */
    public static function faviconMime(): string
    {
        return 'image/png';
    }

    /**
     * The institution's uploaded logo for in-page branding (sidebar, login
     * pages), or null when none is set — callers then keep their own
     * Akademus artwork (the square mark in the sidebar, the wordmark on the
     * auth pages). It's the same uploaded image as the favicon.
     */
    public static function customLogoUrl(): ?string
    {
        $version = self::customFaviconVersion();

        return $version === null ? null : site_url('branding/favicon') . '?v=' . $version;
    }

    public static function hasCustomFavicon(): bool
    {
        return self::customFaviconVersion() !== null;
    }

    /**
     * @return array{mime: string, data: string, original_name: ?string, updated_at: ?string, updated_by: ?int}|null
     */
    public static function customFavicon(): ?array
    {
        try {
            $row = db_connect()->table(self::TABLE)->where('asset_key', self::KEY)->get()->getRowArray();
        } catch (Throwable $e) {
            return null;
        }

        return $row ?: null;
    }

    /**
     * Validates, normalizes (square PNG, transparent padding) and stores an
     * uploaded icon. Re-encoding through GD also means only clean pixel
     * data is ever served back, whatever else the uploaded file contained.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function saveFavicon(UploadedFile $file, ?int $actorId): array
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getTempName()));

        if ($source === false) {
            return ['ok' => false, 'error' => 'That file could not be read as an image. Upload a PNG, JPG or WEBP.'];
        }

        $width  = imagesx($source);
        $height = imagesy($source);

        if ($width < 16 || $height < 16) {
            imagedestroy($source);

            return ['ok' => false, 'error' => 'The image is too small. Use one at least 64×64 pixels (square works best).'];
        }

        $size   = self::FAVICON_SIZE;
        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagealphablending($canvas, true);

        // Fit inside the square without cropping, centered.
        $scale = min($size / $width, $size / $height);
        $dstW  = max(1, (int) round($width * $scale));
        $dstH  = max(1, (int) round($height * $scale));
        imagecopyresampled($canvas, $source, (int) (($size - $dstW) / 2), (int) (($size - $dstH) / 2), 0, 0, $dstW, $dstH, $width, $height);

        ob_start();
        imagepng($canvas, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($source);
        imagedestroy($canvas);

        $db       = db_connect();
        $builder  = $db->table(self::TABLE);
        $now      = date('Y-m-d H:i:s');
        $existing = $builder->select('id')->where('asset_key', self::KEY)->get()->getRowArray();
        $row      = [
            'mime'          => 'image/png',
            'data'          => $png,
            'original_name' => mb_substr($file->getClientName(), 0, 255),
            'updated_by'    => $actorId,
            'updated_at'    => $now,
        ];

        if ($existing) {
            $db->table(self::TABLE)->where('id', $existing['id'])->update($row);
        } else {
            $db->table(self::TABLE)->insert($row + ['asset_key' => self::KEY, 'created_at' => $now]);
        }

        self::forgetCache();
        (new AuditLogModel())->record('branding.favicon_updated', 'branding', null, null, ['original_name' => $row['original_name']], null, $actorId, 'admin');

        return ['ok' => true];
    }

    /** Removes the custom icon so the Akademus default is used again. */
    public static function resetFavicon(?int $actorId): void
    {
        db_connect()->table(self::TABLE)->where('asset_key', self::KEY)->delete();
        self::forgetCache();
        (new AuditLogModel())->record('branding.favicon_reset', 'branding', null, null, null, null, $actorId, 'admin');
    }

    /** Unix timestamp of the custom favicon's last change, or null when using the default. */
    private static function customFaviconVersion(): ?int
    {
        $cached = cache(self::CACHE_KEY);

        if (is_array($cached)) {
            return $cached['v'];
        }

        try {
            $row = db_connect()->table(self::TABLE)->select('updated_at')->where('asset_key', self::KEY)->get()->getRowArray();
        } catch (Throwable $e) {
            // Table not migrated yet / DB unavailable: default icon, and
            // don't cache so it's picked up as soon as it's fixed.
            return null;
        }

        $version = $row ? (int) strtotime((string) $row['updated_at']) : null;
        cache()->save(self::CACHE_KEY, ['v' => $version], 86400);

        return $version;
    }

    private static function forgetCache(): void
    {
        cache()->delete(self::CACHE_KEY);
    }
}
