{{--
    Self-contained branded error page fallback.

    Used only when the active theme cannot render (for example when the
    database is unreachable during a 500 error, or when every theme folder has
    been removed). Zero database queries and zero external assets so it can
    never fail while reporting a failure.
--}}
@php
    $brand = $brand ?? [];
    $siteName = $brand['site_name'] ?? 'Faculty Directory';
    $siteShort = $brand['site_short_name'] ?? $siteName;
    $badgeText = $brand['badge_text'] ?? 'Directory';
    $monogram = $brand['monogram'] ?? 'F';
    $logo = (! empty($brand['use_image_logo']) && ! empty($brand['logo_url'])) ? $brand['logo_url'] : null;
    $status = (int) ($status ?? 500);
    $eyebrow = $eyebrow ?? 'Error';
    $title = $title ?? 'Something went wrong';
    $message = $message ?? 'An unexpected error occurred while loading this page.';
    $hint = $hint ?? null;
    $primaryAction = $primaryAction ?? 'home';
    $homeUrl = $homeUrl ?? '/';
    $adminUrl = $adminUrl ?? '/admin';
    $loginUrl = $loginUrl ?? '/admin/login';
    $showAdminLink = (bool) ($showAdminLink ?? false);
    $contactEmail = $contactEmail ?? ($brand['email'] ?? null);
    $requestedPath = $requestedPath ?? null;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $status }} — {{ $title }} | {{ $siteName }}</title>
    <style>
        :root {
            color-scheme: light dark;
            --brand-primary: #034ea2;
            --brand-accent: #0072bc;
            --bg: #f4f7fb;
            --card: #ffffff;
            --border: rgba(15, 23, 42, 0.1);
            --ink: #0f172a;
            --ink-2: #475569;
            --ink-3: #64748b;
            --pill-bg: rgba(3, 78, 162, 0.08);
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --brand-primary: #38bdf8;
                --brand-accent: #034ea2;
                --bg: #080f1d;
                --card: #0f1a2e;
                --border: rgba(148, 163, 184, 0.18);
                --ink: #f1f5f9;
                --ink-2: #cbd5e1;
                --ink-3: #94a3b8;
                --pill-bg: rgba(56, 189, 248, 0.12);
            }
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
            background: var(--bg);
            color: var(--ink);
            -webkit-font-smoothing: antialiased;
        }
        .card {
            width: 100%;
            max-width: 36rem;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 1.25rem;
            padding: 2.25rem 2rem;
            text-align: center;
            box-shadow: 0 20px 50px -24px rgba(15, 23, 42, 0.25);
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.75rem;
            text-decoration: none;
            color: var(--ink);
        }
        .brand img { max-height: 2.75rem; max-width: 12rem; display: block; }
        .mark {
            width: 2.5rem; height: 2.5rem; border-radius: 0.65rem;
            display: inline-flex; align-items: center; justify-content: center;
            background: #034ea2; color: #fff; font-weight: 800; font-size: 1.15rem;
        }
        .brand-name { font-weight: 800; font-size: 0.95rem; letter-spacing: -0.01em; text-align: left; }
        .brand-sub { display: block; font-size: 0.7rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.12em; color: var(--ink-3); }
        .code {
            font-size: clamp(3.5rem, 11vw, 5.25rem);
            font-weight: 800;
            line-height: 1;
            letter-spacing: -0.04em;
            color: var(--brand-primary);
            margin: 0;
        }
        .eyebrow {
            display: inline-block;
            margin: 0.85rem 0 0.5rem;
            padding: 0.25rem 0.7rem;
            border-radius: 999px;
            background: var(--pill-bg);
            color: var(--brand-primary);
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.14em;
        }
        h1 { font-size: 1.4rem; font-weight: 800; letter-spacing: -0.02em; margin: 0.35rem 0 0.75rem; line-height: 1.25; }
        p { margin: 0 0 0.75rem; line-height: 1.65; color: var(--ink-2); font-size: 0.95rem; }
        .hint { font-size: 0.85rem; color: var(--ink-3); }
        .path {
            display: inline-block;
            margin-top: 0.25rem;
            padding: 0.25rem 0.6rem;
            border-radius: 0.4rem;
            background: var(--pill-bg);
            color: var(--ink-3);
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.78rem;
            word-break: break-all;
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 0.65rem;
            margin-top: 1.75rem;
        }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.45rem;
            padding: 0.65rem 1.2rem; border-radius: 0.65rem;
            font-size: 0.875rem; font-weight: 600; text-decoration: none; cursor: pointer;
            border: 1px solid var(--border); background: transparent; color: var(--ink);
            transition: opacity 0.15s ease, transform 0.15s ease;
        }
        .btn:hover { opacity: 0.9; transform: translateY(-1px); }
        .btn-primary { background: #034ea2; border-color: #034ea2; color: #ffffff; }
        .footer { margin-top: 1.75rem; padding-top: 1.25rem; border-top: 1px solid var(--border); font-size: 0.8rem; color: var(--ink-3); }
        .footer a { color: var(--brand-primary); text-decoration: none; font-weight: 600; }
        .footer a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<main class="card" role="main">
    <a href="{{ $homeUrl }}" class="brand" aria-label="{{ $siteName }}">
        @if ($logo)
            <img src="{{ $logo }}" alt="{{ $siteName }}">
        @else
            <span class="mark">{{ $monogram }}</span>
            <span class="brand-name">
                {{ $siteShort }}
                <span class="brand-sub">{{ $badgeText }}</span>
            </span>
        @endif
    </a>

    <p class="code" aria-hidden="true">{{ $status }}</p>
    <div class="eyebrow">HTTP {{ $status }} · {{ $eyebrow }}</div>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    @if ($hint)
        <p class="hint">{{ $hint }}</p>
    @endif
    @if ($requestedPath)
        <div class="path">{{ $requestedPath }}</div>
    @endif

    <div class="actions">
        @if ($primaryAction === 'reload')
            <button type="button" class="btn btn-primary" onclick="window.location.reload()">Reload Page</button>
            <a href="{{ $homeUrl }}" class="btn">Back to Directory</a>
        @elseif ($primaryAction === 'login')
            <a href="{{ $loginUrl }}" class="btn btn-primary">Sign In</a>
            <a href="{{ $homeUrl }}" class="btn">Back to Directory</a>
        @else
            <a href="{{ $homeUrl }}" class="btn btn-primary">Back to Directory</a>
            <button type="button" class="btn" onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '{{ $homeUrl }}'; }">Go Back</button>
        @endif

        @if ($showAdminLink)
            <a href="{{ $adminUrl }}" class="btn">Admin Panel</a>
        @endif
    </div>

    <div class="footer">
        {{ $siteName }}
        @if ($contactEmail)
            · Need help? <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
        @endif
    </div>
</main>
</body>
</html>
