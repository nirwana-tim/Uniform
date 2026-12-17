<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'HorizonU Uniform') }}</title>
    <meta name="description" content="Login ke {{ config('app.name', 'HorizonU Uniform') }} — Sistem Distribusi Seragam Mahasiswa Universitas Horizon Indonesia">
    <meta name="author" content="JD Nirwana">
    <meta name="copyright" content="JD Nirwana">
    <meta name="theme-color" content="#980517">
    <meta name="robots" content="noindex, nofollow">

    <x-favicon />

    <!-- Scripts & Styles -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-myriad antialiased bg-white text-brand-dark">

<div class="min-h-screen bg-white lg:grid lg:grid-cols-[5fr_4fr]">

    {{-- ===== LEFT: Brand Photo & Identity Panel (Desktop 55.6%) ===== --}}
    <div class="hidden lg:flex relative flex-col items-center justify-center overflow-hidden bg-brand-red select-none">
        <img src="{{ Vite::asset('resources/images/auth/login-bg.webp') }}"
             alt=""
             aria-hidden="true"
             width="1280"
             height="1376"
             decoding="async"
             fetchpriority="high"
             class="absolute inset-0 w-full h-full object-cover object-center">

        {{-- Top maroon atmospheric blur + contrast protection --}}
        <div aria-hidden="true"
             class="pointer-events-none absolute -top-12 left-1/2 -translate-x-1/2 w-[120%] h-80 bg-brand-red/70 rounded-b-[220px] blur-[100px]"></div>
        <div aria-hidden="true"
             class="pointer-events-none absolute inset-0 bg-gradient-to-b from-brand-red/50 via-brand-red/25 to-[#350208]/75"></div>

        {{-- Center Logo & Headline --}}
        <div class="relative z-10 w-full max-w-[495px] px-8 flex flex-col items-center text-center gap-4 animate-fade-up">
            <img src="{{ Vite::asset('resources/images/brand/logo-circle-white.webp') }}"
                 alt="Universitas Horizon Indonesia"
                 width="120"
                 height="120"
                 decoding="async"
                 fetchpriority="high"
                 class="w-24 h-24 xl:w-[120px] xl:h-[120px] rounded-full object-cover shadow-md transition-transform duration-300 hover:scale-[1.03]">

            <div class="flex flex-col items-center gap-3">
                <h1 translate="no" class="font-display font-bold text-2xl xl:text-[28px] leading-[1.2] text-white tracking-tight">
                    HorizonU Uniform
                </h1>
                <p class="font-normal text-base xl:text-[18px] leading-[1.4] text-brand-pinkSoft">
                    Simplifying Uniform Distribution Through Seamless Access, Efficient Management, and Better Student Experiences.
                </p>
            </div>
        </div>

        {{-- Footer Credit --}}
        <div class="absolute bottom-5 inset-x-0 z-10 text-center">
            <a href="https://nirwana.biz.id/"
               x-data="jdnCreditLink"
               :href="currentUrl"
               target="_blank"
               rel="noopener noreferrer"
               data-no-progress
               @click="rotateNext()"
               title="Kunjungi JD Nirwana"
               class="inline-block px-2 py-1 rounded text-[13px] font-semibold leading-[1.4] text-brand-pinkSoft hover:text-white transition-colors select-none cursor-pointer">
                Developed by JD Nirwana
            </a>
        </div>
    </div>

    {{-- ===== RIGHT: Form Area (44.4% Desktop / Full Mobile) ===== --}}
    <div class="flex flex-col items-center justify-center min-h-screen bg-white px-4 py-6 sm:px-8 lg:px-10 xl:px-12">

        {{-- Mobile Compact Branding Banner --}}
        <div class="lg:hidden w-full max-w-[502px] mb-5 rounded-xl overflow-hidden relative bg-brand-red text-white shadow-sm animate-fade-up">
            <img src="{{ Vite::asset('resources/images/auth/login-bg.webp') }}"
                 alt=""
                 aria-hidden="true"
                 width="1280"
                 height="1376"
                 loading="lazy"
                 decoding="async"
                 class="absolute inset-0 w-full h-full object-cover opacity-30">
            <div class="relative z-10 flex items-center gap-3.5 px-5 py-4 bg-gradient-to-r from-brand-red/85 to-[#7A0412]/75">
                <img src="{{ Vite::asset('resources/images/brand/logo-circle-white.webp') }}"
                     alt="Universitas Horizon Indonesia"
                     width="48"
                     height="48"
                     decoding="async"
                     fetchpriority="high"
                     class="w-12 h-12 rounded-full object-cover flex-shrink-0 shadow-sm">
                <div class="min-w-0">
                    <p translate="no" class="font-display font-bold text-lg leading-tight text-white">
                        HorizonU Uniform
                    </p>
                    <p class="text-xs leading-snug text-brand-pinkSoft line-clamp-2 mt-0.5">
                        Sistem Distribusi & Manajemen Seragam Mahasiswa
                    </p>
                </div>
            </div>
        </div>

        {{-- Auth Card (#F5F5F5 + #F0DADC border + 12px radius) --}}
        <div class="w-full max-w-[502px] bg-brand-cardBg border border-brand-pinkSoft rounded-xl px-6 py-7 sm:px-10 sm:py-8 animate-fade-up">
            {{ $slot }}
        </div>

        {{-- Mobile Footer --}}
        <div class="lg:hidden mt-5 text-center">
            <a href="https://nirwana.biz.id/"
               x-data="jdnCreditLink"
               :href="currentUrl"
               target="_blank"
               rel="noopener noreferrer"
               data-no-progress
               @click="rotateNext()"
               title="Kunjungi JD Nirwana"
               class="inline-block px-2 py-1 rounded text-xs font-medium text-brand-muted hover:text-brand-red transition-colors select-none cursor-pointer">
                Developed by JD Nirwana
            </a>
        </div>
    </div>

</div>

@stack('scripts')

</body>
</html>
