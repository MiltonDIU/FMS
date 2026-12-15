<?php

namespace App\Helpers;

use Illuminate\Support\Facades\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders branded HTTP error pages through the active frontend theme.
 *
 * Every installed theme ships its own `error.blade.php`, so a 404, 403 or 500
 * matches the institution's branding, palette, typography and dark mode rather
 * than dropping visitors onto Laravel's plain grey screen.
 *
 * Rendering a theme layout runs the header view composer and reads settings.
 * When the database itself is what failed — or when no theme is installed —
 * that render can throw; catching and falling back to `frontend.error-fallback`
 * guarantees an error page never triggers a second error.
 */
class ErrorPage
{
    public const FALLBACK_VIEW = 'frontend.error-fallback';

    /**
     * Copy for each standard HTTP error status.
     *
     * @var array<int, array{eyebrow: string, title: string, message: string, hint: string, primary_action: string}>
     */
    public const CATALOG = [
        401 => [
            'eyebrow' => 'Authentication Required',
            'title' => 'Sign in to continue',
            'message' => 'This page requires an authenticated account. Please sign in with your institutional credentials to view it.',
            'hint' => 'If you followed an activation or password-reset link, request a fresh one from the administration.',
            'primary_action' => 'login',
        ],
        403 => [
            'eyebrow' => 'Access Restricted',
            'title' => 'You do not have permission to view this page',
            'message' => 'This resource is restricted or not available to your current account.',
            'hint' => 'If you believe you should have access, please sign in with an authorised account or contact the site administrator.',
            'primary_action' => 'home',
        ],
        404 => [
            'eyebrow' => 'Page Not Found',
            'title' => 'We couldn\'t find that page',
            'message' => 'The faculty profile, department, publication, or address you requested may have moved, been archived, or never existed.',
            'hint' => 'Check the web address for typos, or return to the directory to search by name, faculty, or department.',
            'primary_action' => 'home',
        ],
        419 => [
            'eyebrow' => 'Session Expired',
            'title' => 'Your page session has expired',
            'message' => 'For your security, the form or page timed out after a period of inactivity.',
            'hint' => 'Reload the page and try your action again.',
            'primary_action' => 'reload',
        ],
        429 => [
            'eyebrow' => 'Rate Limit Reached',
            'title' => 'Too many requests',
            'message' => 'We received more requests than allowed from your connection in a short window.',
            'hint' => 'Please wait a moment and try again.',
            'primary_action' => 'reload',
        ],
        500 => [
            'eyebrow' => 'Server Error',
            'title' => 'Something went wrong on our end',
            'message' => 'An unexpected error prevented us from completing your request. The issue has been logged for our team.',
            'hint' => 'Please try again in a few moments, or return to the directory homepage.',
            'primary_action' => 'home',
        ],
        503 => [
            'eyebrow' => 'Service Unavailable',
            'title' => 'The directory is temporarily unavailable',
            'message' => 'We are briefly unable to handle your request due to maintenance or high load.',
            'hint' => 'Please check back in a little while.',
            'primary_action' => 'reload',
        ],
    ];

    /**
     * Render the error page HTML for the given HTTP status code.
     */
    public static function render(int $status, ?Throwable $exception = null): string
    {
        $data = static::payload($status, $exception);

        try {
            $slug = Theme::active();

            if ($slug !== '') {
                $view = Theme::PREFIX . $slug . '.error';

                if (View::exists($view)) {
                    return view($view, $data)->render();
                }
            }
        } catch (Throwable) {
            // Fall through to the self-contained fallback when the database,
            // theme assets, or header view composer cannot run.
        }

        return view(static::FALLBACK_VIEW, $data)->render();
    }

    /**
     * Build the view data shared by every theme's error page and the fallback.
     *
     * @return array<string, mixed>
     */
    public static function payload(int $status, ?Throwable $exception = null): array
    {
        $meta = static::metaFor($status);
        $brand = static::safeBranding();

        $customMessage = static::safeCustomMessage($status, $exception);
        $requestedPath = static::requestedPath();

        $isAdminPath = false;
        $isAuthenticated = false;

        try {
            if (app()->bound('request')) {
                $isAdminPath = request()->is('admin', 'admin/*');
            }
            $isAuthenticated = auth()->check();
        } catch (Throwable) {
            // Ignore when session or auth is unavailable during an error.
        }

        return [
            'status' => $status,
            'eyebrow' => $meta['eyebrow'],
            'title' => $meta['title'],
            'message' => $customMessage ?? $meta['message'],
            'hint' => $meta['hint'],
            'primaryAction' => $meta['primary_action'],
            'brand' => $brand,
            'requestedPath' => $requestedPath,
            'homeUrl' => static::safeUrl('/'),
            'adminUrl' => static::safeUrl('/admin'),
            'loginUrl' => static::safeUrl('/admin/login'),
            'showAdminLink' => $isAdminPath || $isAuthenticated,
            'contactEmail' => $brand['email'] ?? null,
        ];
    }

    /**
     * @return array{eyebrow: string, title: string, message: string, hint: string, primary_action: string}
     */
    protected static function metaFor(int $status): array
    {
        if (isset(self::CATALOG[$status])) {
            return self::CATALOG[$status];
        }

        if ($status >= 500) {
            return self::CATALOG[500];
        }

        return [
            'eyebrow' => 'Request Error',
            'title' => 'Unable to complete your request',
            'message' => 'The request could not be processed as sent.',
            'hint' => 'Return to the directory homepage and try again.',
            'primary_action' => 'home',
        ];
    }

    /**
     * Resolve branding from settings, falling back to hardcoded defaults if
     * the database or cache is unavailable.
     *
     * @return array<string, mixed>
     */
    protected static function safeBranding(): array
    {
        try {
            return Branding::all();
        } catch (Throwable) {
            $out = [];
            foreach (Branding::DEFAULTS as $fullKey => $value) {
                $bare = substr($fullKey, strlen(Branding::PREFIX));
                $out[$bare] = $value;
            }
            $out['logo_url'] = null;
            $out['use_image_logo'] = false;
            $out['social_links'] = [];

            return $out;
        }
    }

    /**
     * Allow an explicit, human-written message on 403/429/503 responses while
     * shielding visitors from internal framework messages (model names, SQL,
     * file paths, or raw route errors).
     */
    protected static function safeCustomMessage(int $status, ?Throwable $exception): ?string
    {
        if (! $exception instanceof HttpExceptionInterface) {
            return null;
        }

        if (! in_array($status, [403, 429, 503], true)) {
            return null;
        }

        $message = trim($exception->getMessage());

        if ($message === '' || mb_strlen($message) > 240) {
            return null;
        }

        if (preg_match('/SQLSTATE|App\\\\|Illuminate\\\\|Symfony\\\\|\/home\/|\/var\/|route \[|No query results/i', $message)) {
            return null;
        }

        return $message;
    }

    protected static function requestedPath(): ?string
    {
        try {
            if (! app()->bound('request')) {
                return null;
            }

            $path = '/' . ltrim(request()->path(), '/');

            return mb_strimwidth($path, 0, 120, '…');
        } catch (Throwable) {
            return null;
        }
    }

    protected static function safeUrl(string $path): string
    {
        try {
            return url($path);
        } catch (Throwable) {
            return $path;
        }
    }
}
