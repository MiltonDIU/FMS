@extends('frontend.themes.theme_ledger.layouts.app')

@section('title', $status . ' — ' . $title . ($brand['meta_title_suffix'] ?? ''))

@section('meta_description', $message)

@section('seo')
    <meta name="robots" content="noindex">
@endsection

@section('content')
    <article class="py-6 md:py-12 max-w-3xl">
        {{-- Running head + Ledger's signature double rule --}}
        <div class="flex flex-wrap items-baseline justify-between gap-3 pb-3 rule-double-b">
            <span class="label" style="color: var(--brand-ink);">
                HTTP {{ $status }} &middot; {{ $eyebrow }}
            </span>
            <span class="figure">{{ $brand['site_name'] }}</span>
        </div>

        {{-- Hanging gutter layout: tabular status figure beside the editorial notice --}}
        <div class="pt-8 pb-8 grid grid-cols-1 sm:grid-cols-[7.5rem_1fr] gap-4 sm:gap-8 items-start">
            <div class="font-mono font-bold text-5xl sm:text-6xl leading-none tracking-tight select-none"
                 style="font-variant-numeric: tabular-nums; color: var(--brand-ink);"
                 aria-hidden="true">
                {{ $status }}
            </div>

            <div class="min-w-0">
                <h1 class="title-lg">{{ $title }}</h1>

                <p class="lede mt-4">{{ $message }}</p>

                @if(! empty($hint))
                    <p class="mt-3 text-sm leading-relaxed" style="color: var(--ink-3);">
                        {{ $hint }}
                    </p>
                @endif

                {{-- Squared-off Ledger controls --}}
                <div class="mt-7 flex flex-wrap items-center gap-3">
                    @if($primaryAction === 'reload')
                        <button type="button" onclick="window.location.reload()"
                                class="btn"
                                style="background: var(--ink); color: var(--paper); border-color: var(--ink);">
                            Reload Page
                        </button>
                        <a href="{{ $homeUrl }}" class="btn">Back to Directory</a>
                    @elseif($primaryAction === 'login')
                        <a href="{{ $loginUrl }}"
                           class="btn"
                           style="background: var(--ink); color: var(--paper); border-color: var(--ink);">
                            Sign In
                        </a>
                        <a href="{{ $homeUrl }}" class="btn">Back to Directory</a>
                    @else
                        <a href="{{ $homeUrl }}"
                           class="btn"
                           style="background: var(--ink); color: var(--paper); border-color: var(--ink);">
                            &larr; Back to Directory
                        </a>
                        <button type="button"
                                onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '{{ $homeUrl }}'; }"
                                class="btn">
                            Go Back
                        </button>
                    @endif

                    @if($showAdminLink)
                        <a href="{{ $adminUrl }}" class="btn">Admin Panel</a>
                    @endif
                </div>
            </div>
        </div>

        {{-- Ruled index metadata --}}
        <dl class="rule-hard divide-y" style="border-color: var(--rule-soft);">
            <div class="py-3 grid grid-cols-1 sm:grid-cols-[7.5rem_1fr] gap-1 sm:gap-8 items-baseline">
                <dt class="label">Status</dt>
                <dd class="figure" style="color: var(--ink-2);">{{ $status }} {{ $eyebrow }}</dd>
            </div>

            @if(! empty($requestedPath))
                <div class="py-3 grid grid-cols-1 sm:grid-cols-[7.5rem_1fr] gap-1 sm:gap-8 items-baseline">
                    <dt class="label">Address</dt>
                    <dd class="figure break-all" style="color: var(--ink-2);">{{ $requestedPath }}</dd>
                </div>
            @endif

            <div class="py-3 grid grid-cols-1 sm:grid-cols-[7.5rem_1fr] gap-1 sm:gap-8 items-baseline">
                <dt class="label">Institution</dt>
                <dd class="text-sm" style="color: var(--ink-2);">
                    {{ $brand['site_name'] }}
                    @if(! empty($contactEmail))
                        &mdash; <a href="mailto:{{ $contactEmail }}" class="link">{{ $contactEmail }}</a>
                    @endif
                </dd>
            </div>
        </dl>
    </article>
@endsection
