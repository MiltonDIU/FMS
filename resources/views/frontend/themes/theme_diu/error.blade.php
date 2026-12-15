@extends('frontend.themes.theme_diu.layouts.app')

@section('title', $status . ' — ' . $title . ($brand['meta_title_suffix'] ?? ''))

@section('meta_description', $message)

@section('seo')
    <meta name="robots" content="noindex">
@endsection

@section('content')
    <section class="py-8 md:py-14 flex items-center justify-center">
        <div class="w-full max-w-2xl bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
            {{-- Brand top bar --}}
            <div class="h-1.5 w-full bg-gradient-to-r from-diu-primary-dark via-diu-primary to-diu-accent"></div>

            <div class="p-6 sm:p-10 text-center">
                {{-- Branded lockup --}}
                <div class="flex justify-center mb-6">
                    @if(! empty($brand['use_image_logo']) && ! empty($brand['logo_url']))
                        <img src="{{ $brand['logo_url'] }}" alt="{{ $brand['site_name'] }}"
                             class="h-10 w-auto max-w-[13rem] object-contain" />
                    @else
                        <div class="inline-flex items-center gap-3 px-4 py-2 rounded-xl bg-slate-50 border border-slate-200">
                            <span class="flex items-center justify-center w-9 h-9 rounded-lg bg-diu-primary text-white font-display font-extrabold text-lg">
                                {{ $brand['monogram'] }}
                            </span>
                            <div class="text-left">
                                <p class="font-display font-extrabold text-sm text-diu-primary leading-tight">{{ $brand['site_short_name'] }}</p>
                                <p class="text-[10px] font-semibold uppercase tracking-widest text-slate-500">{{ $brand['badge_text'] }}</p>
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Status numeral + badge --}}
                <p class="font-display font-black text-6xl sm:text-7xl tracking-tight text-diu-primary leading-none select-none" aria-hidden="true">
                    {{ $status }}
                </p>

                <div class="mt-4 inline-flex items-center gap-2 px-3 py-1 rounded-full bg-diu-primary/10 text-diu-primary text-[11px] font-bold uppercase tracking-widest">
                    <span>HTTP {{ $status }}</span>
                    <span class="opacity-40">&bull;</span>
                    <span>{{ $eyebrow }}</span>
                </div>

                <h1 class="mt-4 font-display font-extrabold text-2xl sm:text-3xl text-slate-900 tracking-tight">
                    {{ $title }}
                </h1>

                <p class="mt-3 text-sm sm:text-base text-slate-600 leading-relaxed max-w-lg mx-auto">
                    {{ $message }}
                </p>

                @if(! empty($hint))
                    <p class="mt-2 text-xs sm:text-sm text-slate-500 max-w-lg mx-auto">
                        {{ $hint }}
                    </p>
                @endif

                @if(! empty($requestedPath))
                    <div class="mt-5 inline-flex items-center gap-2 max-w-full px-3 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-xs font-mono text-slate-500">
                        <span class="shrink-0 uppercase text-[10px] font-bold tracking-wider text-slate-400">Path</span>
                        <span class="truncate">{{ $requestedPath }}</span>
                    </div>
                @endif

                {{-- Actions --}}
                <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                    @if($primaryAction === 'reload')
                        <button type="button" onclick="window.location.reload()"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-diu-primary hover:bg-diu-primary-hover text-white text-sm font-semibold shadow-sm transition-colors cursor-pointer">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                            Reload Page
                        </button>
                        <a href="{{ $homeUrl }}"
                           class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-700 text-sm font-semibold transition-colors">
                            Back to Directory
                        </a>
                    @elseif($primaryAction === 'login')
                        <a href="{{ $loginUrl }}"
                           class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-diu-primary hover:bg-diu-primary-hover text-white text-sm font-semibold shadow-sm transition-colors">
                            Sign In
                        </a>
                        <a href="{{ $homeUrl }}"
                           class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-700 text-sm font-semibold transition-colors">
                            Back to Directory
                        </a>
                    @else
                        <a href="{{ $homeUrl }}"
                           class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-diu-primary hover:bg-diu-primary-hover text-white text-sm font-semibold shadow-sm transition-colors">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                            Back to Directory
                        </a>
                        <button type="button"
                                onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '{{ $homeUrl }}'; }"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-700 text-sm font-semibold transition-colors cursor-pointer">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                            Go Back
                        </button>
                    @endif

                    @if($showAdminLink)
                        <a href="{{ $adminUrl }}"
                           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-slate-700 text-sm font-semibold transition-colors">
                            Admin Panel
                        </a>
                    @endif
                </div>
            </div>

            {{-- Branded support footer --}}
            <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-slate-500">
                <span class="font-semibold text-slate-600">{{ $brand['site_name'] }}</span>
                @if(! empty($contactEmail))
                    <span>
                        Need assistance?
                        <a href="mailto:{{ $contactEmail }}" class="font-semibold text-diu-primary hover:underline">{{ $contactEmail }}</a>
                    </span>
                @endif
            </div>
        </div>
    </section>
@endsection
