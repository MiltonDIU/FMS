@extends('frontend.themes.theme_modern.layouts.app')

@section('title', $status . ' — ' . $title . ($brand['meta_title_suffix'] ?? ''))

@section('meta_description', $message)

@section('seo')
    <meta name="robots" content="noindex">
@endsection

@section('content')
    <section class="py-8 md:py-16 flex items-center justify-center">
        <div class="w-full max-w-3xl space-y-4">
            {{-- Main Bento Hero Card --}}
            <div class="card relative overflow-hidden p-7 sm:p-11">
                <div class="pointer-events-none absolute -top-24 -right-24 w-72 h-72 rounded-full opacity-15 blur-3xl"
                     style="background: radial-gradient(circle, var(--color-diu-primary), var(--color-diu-accent-light));"
                     aria-hidden="true"></div>

                <div class="relative flex flex-col md:flex-row md:items-center gap-6 md:gap-10">
                    {{-- Left: Status emblem --}}
                    <div class="shrink-0 flex md:flex-col items-center md:items-start gap-4">
                        <div class="inline-flex items-center justify-center px-5 py-4 rounded-2xl border"
                             style="background: color-mix(in srgb, var(--color-diu-primary) 9%, var(--surface-subtle));
                                    border-color: color-mix(in srgb, var(--color-diu-primary) 22%, var(--border-soft));">
                            <span class="font-display font-black text-5xl sm:text-6xl tracking-tight leading-none"
                                  style="color: var(--color-diu-primary);"
                                  aria-hidden="true">{{ $status }}</span>
                        </div>

                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold uppercase tracking-widest"
                              style="background: var(--surface-subtle); color: var(--text-muted); border: 1px solid var(--border-soft);">
                            HTTP {{ $status }} &middot; {{ $eyebrow }}
                        </span>
                    </div>

                    {{-- Right: Message & actions --}}
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2.5 mb-3">
                            @if(! empty($brand['use_image_logo']) && ! empty($brand['logo_url']))
                                <img src="{{ $brand['logo_url'] }}" alt="{{ $brand['site_name'] }}"
                                     class="h-7 w-auto max-w-[10rem] object-contain" />
                            @else
                                <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg text-white font-display font-extrabold text-xs"
                                      style="background: var(--color-diu-primary);">
                                    {{ $brand['monogram'] }}
                                </span>
                                <span class="text-xs font-bold uppercase tracking-wider" style="color: var(--text-muted);">
                                    {{ $brand['site_name'] }}
                                </span>
                            @endif
                        </div>

                        <h1 class="font-display font-extrabold text-2xl sm:text-3xl tracking-tight leading-tight"
                            style="color: var(--text-strong);">
                            {{ $title }}
                        </h1>

                        <p class="mt-3 text-sm sm:text-base leading-relaxed" style="color: var(--text-base);">
                            {{ $message }}
                        </p>

                        @if(! empty($hint))
                            <p class="mt-2 text-xs sm:text-sm leading-relaxed" style="color: var(--text-muted);">
                                {{ $hint }}
                            </p>
                        @endif

                        <div class="mt-7 flex flex-wrap items-center gap-3">
                            @if($primaryAction === 'reload')
                                <button type="button" onclick="window.location.reload()"
                                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-white text-sm font-semibold shadow-sm transition-opacity hover:opacity-95 cursor-pointer"
                                        style="background: var(--color-diu-primary);">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                                    Reload Page
                                </button>
                                <a href="{{ $homeUrl }}"
                                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold border transition-colors"
                                   style="background: var(--surface-subtle); border-color: var(--border-soft); color: var(--text-strong);">
                                    Back to Directory
                                </a>
                            @elseif($primaryAction === 'login')
                                <a href="{{ $loginUrl }}"
                                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-white text-sm font-semibold shadow-sm transition-opacity hover:opacity-95"
                                   style="background: var(--color-diu-primary);">
                                    Sign In
                                </a>
                                <a href="{{ $homeUrl }}"
                                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold border transition-colors"
                                   style="background: var(--surface-subtle); border-color: var(--border-soft); color: var(--text-strong);">
                                    Back to Directory
                                </a>
                            @else
                                <a href="{{ $homeUrl }}"
                                   class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-white text-sm font-semibold shadow-sm transition-opacity hover:opacity-95"
                                   style="background: var(--color-diu-primary);">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                                    Back to Directory
                                </a>
                                <button type="button"
                                        onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '{{ $homeUrl }}'; }"
                                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold border transition-colors cursor-pointer"
                                        style="background: var(--surface-subtle); border-color: var(--border-soft); color: var(--text-strong);">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                                    Go Back
                                </button>
                            @endif

                            @if($showAdminLink)
                                <a href="{{ $adminUrl }}"
                                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold border transition-colors"
                                   style="background: var(--surface-subtle); border-color: var(--border-soft); color: var(--text-strong);">
                                    Admin Panel
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- Bento Utility Strip --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="card px-5 py-4 flex items-center justify-between gap-3">
                    <span class="text-[11px] font-bold uppercase tracking-wider shrink-0" style="color: var(--text-muted);">
                        Requested URL
                    </span>
                    <span class="font-mono text-xs truncate" style="color: var(--text-strong);">
                        {{ $requestedPath ?: '/' }}
                    </span>
                </div>

                <div class="card px-5 py-4 flex items-center justify-between gap-3">
                    <span class="text-[11px] font-bold uppercase tracking-wider shrink-0" style="color: var(--text-muted);">
                        Support
                    </span>
                    @if(! empty($contactEmail))
                        <a href="mailto:{{ $contactEmail }}" class="text-xs font-semibold truncate hover:underline" style="color: var(--color-diu-primary);">
                            {{ $contactEmail }}
                        </a>
                    @else
                        <span class="text-xs truncate" style="color: var(--text-base);">{{ $brand['site_name'] }}</span>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection
