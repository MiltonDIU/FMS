@extends('frontend.themes.theme_lumina.layouts.app')

@section('title', $status . ' — ' . $title . ($brand['meta_title_suffix'] ?? ''))

@section('meta_description', $message)

@section('seo')
    <meta name="robots" content="noindex">
@endsection

@section('content')
    <section class="py-10 md:py-16 flex items-center justify-center">
        <div class="glass w-full max-w-2xl overflow-hidden"
             style="border-radius: var(--radius-panel);">

            <div class="p-8 sm:p-12 text-center">
                {{-- Branded header mark --}}
                <div class="flex justify-center mb-6">
                    @if(! empty($brand['use_image_logo']) && ! empty($brand['logo_url']))
                        <img src="{{ $brand['logo_url'] }}" alt="{{ $brand['site_name'] }}"
                             class="h-9 w-auto max-w-[13rem] object-contain" />
                    @else
                        <div class="inline-flex items-center gap-2.5">
                            <span class="grid place-items-center h-8 w-8 rounded-xl font-display text-xs font-extrabold text-white"
                                  style="background: linear-gradient(135deg, var(--color-diu-primary), var(--color-diu-accent));">
                                {{ $brand['monogram'] }}
                            </span>
                            <span class="eyebrow-quiet">{{ $brand['site_name'] }}</span>
                        </div>
                    @endif
                </div>

                <p class="display-xl display-spectrum select-none" aria-hidden="true">{{ $status }}</p>

                <p class="eyebrow mt-4">HTTP {{ $status }} &middot; {{ $eyebrow }}</p>

                <h1 class="display-md mt-3">{{ $title }}</h1>

                <p class="lede mt-4 mx-auto">{{ $message }}</p>

                @if(! empty($hint))
                    <p class="mt-2.5 text-sm mx-auto max-w-lg" style="color: var(--ink-4);">
                        {{ $hint }}
                    </p>
                @endif

                {{-- Actions --}}
                <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                    @if($primaryAction === 'reload')
                        <button type="button" onclick="window.location.reload()"
                                class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl text-sm font-semibold text-white transition-opacity hover:opacity-90 cursor-pointer"
                                style="background: var(--color-diu-primary);">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                            Reload Page
                        </button>
                        <a href="{{ $homeUrl }}"
                           class="glass-soft inline-flex items-center gap-2 px-6 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                           style="color: var(--ink);">
                            Back to Directory
                        </a>
                    @elseif($primaryAction === 'login')
                        <a href="{{ $loginUrl }}"
                           class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl text-sm font-semibold text-white transition-opacity hover:opacity-90"
                           style="background: var(--color-diu-primary);">
                            Sign In
                        </a>
                        <a href="{{ $homeUrl }}"
                           class="glass-soft inline-flex items-center gap-2 px-6 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                           style="color: var(--ink);">
                            Back to Directory
                        </a>
                    @else
                        <a href="{{ $homeUrl }}"
                           class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl text-sm font-semibold text-white transition-opacity hover:opacity-90"
                           style="background: var(--color-diu-primary);">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                            Back to Directory
                        </a>
                        <button type="button"
                                onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '{{ $homeUrl }}'; }"
                                class="glass-soft inline-flex items-center gap-2 px-6 py-2.5 rounded-xl text-sm font-semibold transition-colors cursor-pointer"
                                style="color: var(--ink);">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                            Go Back
                        </button>
                    @endif

                    @if($showAdminLink)
                        <a href="{{ $adminUrl }}"
                           class="glass-soft inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                           style="color: var(--ink);">
                            Admin Panel
                        </a>
                    @endif
                </div>
            </div>

            {{-- Footer metadata strip --}}
            <div class="glass-soft px-6 py-4 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs"
                 style="border-inline: 0; border-bottom: 0; color: var(--ink-4);">
                <span class="numeral truncate max-w-full" style="color: var(--ink-3);">
                    {{ $requestedPath ?: '/' }}
                </span>
                @if(! empty($contactEmail))
                    <a href="mailto:{{ $contactEmail }}" class="font-semibold hover:underline shrink-0" style="color: var(--brand-ink);">
                        {{ $contactEmail }}
                    </a>
                @else
                    <span class="shrink-0">{{ $brand['site_name'] }}</span>
                @endif
            </div>
        </div>
    </section>
@endsection
