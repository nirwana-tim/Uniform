<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#980416">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ isset($title) ? $title . ' — ' : '' }}{{ config('app.name', 'Horizon') }}</title>
    <meta name="description" content="Uniform Distribution & Inventory Management System — {{ config('app.name') }}">
    <meta name="author" content="JD Nirwana">
    <meta name="copyright" content="JD Nirwana">

    <x-favicon />

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">

    <!-- Scripts & Styles -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>window.DASHBOARD_URL = @json(route('dashboard'));</script>

    @stack('styles')
@php
    use App\Enums\Role;
    $isSidebarLayout = auth()->check() && auth()->user()->hasAnyRole([Role::SuperAdmin, Role::Admin, Role::Staff]);
    $isBottomNavLayout = auth()->check() && auth()->user()->hasRole(Role::Student);
@endphp
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-800 {{ $isSidebarLayout ? 'h-screen overflow-clip' : '' }}" style="touch-action: manipulation">

@if($isSidebarLayout)
    {{-- ===== SIDEBAR LAYOUT (Admin & Super Admin) ===== --}}
    <div class="flex h-screen overflow-clip bg-gray-50">

        {{-- Sidebar --}}
        <x-sidebar />

        {{-- Main area --}}
        <div class="flex-1 flex flex-col min-w-0 overflow-clip">
            {{-- Topbar --}}
            <x-topbar />

            {{-- Page Content --}}
            <main class="relative flex-1 overflow-y-auto overflow-x-hidden custom-scroll p-4 sm:p-6 @role('staff') pb-20 lg:pb-6 @endrole">
                <div class="max-w-7xl mx-auto w-full animate-fade-in">
                    {{-- Session Flash Messages --}}
                    @if(session('success'))
                        <x-alert type="success" :auto-dismiss="true">{{ session('success') }}</x-alert>
                    @endif
                    @if(session('error'))
                        <x-alert type="error">{{ session('error') }}</x-alert>
                    @endif
                    @if(session('warning'))
                        <x-alert type="warning">{{ session('warning') }}</x-alert>
                    @endif
                    @if(session('info'))
                        <x-alert type="info" :auto-dismiss="true">{{ session('info') }}</x-alert>
                    @endif

                    @isset($header)
                        <div class="mb-6">
                            {{ $header }}
                        </div>
                    @endisset

                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>

    @role('staff')
        <div class="lg:hidden"><x-bottom-nav /></div>
    @endrole

@elseif($isBottomNavLayout)
    {{-- ===== BOTTOM NAV LAYOUT (Staff & Student) ===== --}}
    <div class="min-h-screen bg-gray-50 pb-20">

        {{-- Simple topbar --}}
        <x-topbar :simple="true" />

        {{-- Page Content --}}
        <main class="px-4 py-5 animate-fade-in">

            {{-- Session Flash Messages --}}
            @if(session('success'))
                <x-alert type="success" :auto-dismiss="true">{{ session('success') }}</x-alert>
            @endif
            @if(session('error'))
                <x-alert type="error">{{ session('error') }}</x-alert>
            @endif
            @if(session('warning'))
                <x-alert type="warning">{{ session('warning') }}</x-alert>
            @endif
            @if(session('info'))
                <x-alert type="info" :auto-dismiss="true">{{ session('info') }}</x-alert>
            @endif

            @isset($header)
                <div class="mb-4">
                    {{ $header }}
                </div>
            @endisset

            {{ $slot }}
        </main>

        {{-- Bottom Navigation --}}
        <x-bottom-nav />
    </div>

@else
    {{-- ===== FALLBACK LAYOUT ===== --}}
    <div class="min-h-screen bg-gray-50">
        <main class="p-4 sm:p-6">
            <div class="max-w-7xl mx-auto w-full">
                @if(session('success'))
                    <x-alert type="success" :auto-dismiss="true">{{ session('success') }}</x-alert>
                @endif
                @if(session('error'))
                    <x-alert type="error">{{ session('error') }}</x-alert>
                @endif
                @if(session('warning'))
                    <x-alert type="warning">{{ session('warning') }}</x-alert>
                @endif
                @if(session('info'))
                    <x-alert type="info" :auto-dismiss="true">{{ session('info') }}</x-alert>
                @endif

                @isset($header)
                    <div class="mb-6">
                        {{ $header }}
                    </div>
                @endisset

                {{ $slot }}
            </div>
        </main>
    </div>
@endif

@stack('scripts')

<form id="logout-form" method="POST" action="{{ route('logout') }}" class="hidden" aria-hidden="true">
    @csrf
</form>
</body>
</html>
