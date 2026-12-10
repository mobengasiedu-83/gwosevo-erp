<?php

namespace App\Support;

use App\Domain\Administration\Settings;

/**
 * The identity every outbound mail carries.
 *
 * Laravel's stock mail theme prints "Laravel" in the header, the salutation and the footer, and its
 * header points at an image hosted on laravel.com. Both are wrong for this installation, and a mail
 * client cannot read a file from the server's disk, so the logo is served from a public URL: the
 * packaged GWO SEVO mark by default, or the uploaded company logo when that upload is a format mail
 * clients render. WebP is skipped because Outlook does not display it, so an upload in that format
 * falls back to the packaged PNG rather than showing a broken image.
 */
class MailBrand
{
    /**
     * The company name printed as the salutation and in the footer.
     */
    public static function name(): string
    {
        $name = trim((string) app(Settings::class)->get('company_name'));

        return $name !== '' ? $name : (string) config('erp.brand.name');
    }

    /**
     * An absolute URL a mail client can fetch, never a storage path.
     */
    public static function logoUrl(): string
    {
        $override = trim((string) config('erp.brand.email_logo'));

        if ($override !== '') {
            return $override;
        }

        $path = (string) app(Settings::class)->get('logo_path');

        if ($path !== '' && preg_match('/\.(png|jpe?g)$/i', $path) === 1) {
            return route('branding.logo');
        }

        return asset('images/brand/logo-email.png');
    }
}
