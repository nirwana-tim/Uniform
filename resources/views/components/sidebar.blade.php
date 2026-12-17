{{--
  Sidebar Component — Admin, Finance & Super Admin
  Used in layouts/app.blade.php
--}}
@php
    $masterDataRoutes = [
        'master-data.faculty.*',
        'master-data.study-program.*',
        'master-data.student-generation.*',
        'master-data.item-category.*',
        'master-data.item-type.*',
        'master-data.item-department.*',
        'master-data.item-size.*',
        'master-data.item.*',
        'master-data.item-price.*',
        'master-data.vendor.*',
        'master-data.student-level.*',
    ];
    $studentsRoutes = ['finance.eligibility.*', 'students.*'];
    $studentsOpen = request()->routeIs($studentsRoutes) ? 'true' : 'false';
    $distributionRoutes = [
        'distribution.entitlement.*',
        'distribution.size-events.*',
        'distribution.size-monitor.*',
        'distribution.distribution-schedule.*',
        'distribution.scan.*',
        'distribution.pickup-reminder.*',
    ];
    $inventoryRoutes = ['inventory.stock-receive.*', 'inventory.stock-opname.*', 'inventory.stock-balance.*', 'inventory.stock-movement.*'];
    $reportsRoutes = ['report.distribution-recap*', 'report.student-checklist*', 'report.gpm-cost*'];
    $importExportRoutes = ['import.*', 'report.index'];
    $systemRoutes = ['admin.user.*', 'system.smtp*'];

    $masterOpen = request()->routeIs($masterDataRoutes) ? 'true' : 'false';
    $distributionOpen = request()->routeIs($distributionRoutes) ? 'true' : 'false';
    $inventoryOpen = request()->routeIs($inventoryRoutes) ? 'true' : 'false';
    $reportsOpen = request()->routeIs($reportsRoutes) ? 'true' : 'false';
    $importExportOpen = request()->routeIs($importExportRoutes) ? 'true' : 'false';
    $systemOpen = request()->routeIs($systemRoutes) ? 'true' : 'false';
@endphp
<aside x-data="{ collapsed: false, mobileOpen: false, userMenuOpen: false, masterOpen: {{ $masterOpen }}, distributionOpen: {{ $distributionOpen }}, studentsOpen: {{ $studentsOpen }}, inventoryOpen: {{ $inventoryOpen }}, reportsOpen: {{ $reportsOpen }}, importExportOpen: {{ $importExportOpen }}, systemOpen: {{ $systemOpen }} }" x-init="setTimeout(() => $el.classList.add('sidebar-transition'), 50)" @toggle-sidebar.window="mobileOpen = !mobileOpen"
    class="fixed inset-y-0 left-0 z-30 flex-shrink-0 bg-white border-r border-gray-200 flex flex-col h-full overflow-hidden custom-scroll transition-transform duration-250 lg:transform-none lg:static lg:z-auto"
    :class="{
        'w-16': collapsed,
        'w-64': !collapsed,
        'translate-x-0': mobileOpen,
        '-translate-x-full': !mobileOpen
    }">

    {{-- Logo / Brand --}}
    <div class="h-14 border-b border-gray-100 flex-shrink-0 flex items-center overflow-hidden"
        :class="collapsed ? 'justify-center px-0' : 'justify-between px-4'">

        {{-- Expanded: Logo + text --}}
        <a x-show="!collapsed" href="{{ route('dashboard') }}" class="flex items-center gap-2 min-w-0">
            <img src="{{ Vite::asset('resources/images/brand/logo-uhi.webp') }}" alt="{{ config('app.name', 'Horizon') }}"
                 width="32" height="32" decoding="async" fetchpriority="high"
                 class="w-8 h-8 object-contain flex-shrink-0">
            <div class="min-w-0">
                <p translate="no" class="font-headline-sm text-headline-sm text-primary font-bold leading-tight truncate">{{ config('app.name', 'Horizon') }}</p>
            </div>
        </a>

        {{-- Expanded: Collapse button --}}
        <button x-show="!collapsed" x-cloak @click="collapsed = true" title="Collapse sidebar" aria-label="Ciutkan sidebar"
            class="p-1.5 rounded-md text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors flex-shrink-0">
            <svg aria-hidden="true" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M11 19l-7-7 7-7m8 14l-7-7 7-7" />
            </svg>
        </button>

        {{-- Collapsed: Single centered expand button --}}
        <button x-show="collapsed" x-cloak @click="collapsed = false" title="Expand sidebar" aria-label="Perluas sidebar"
            class="w-10 h-10 flex items-center justify-center rounded-lg hover:bg-primary-50 transition-colors">
            <img src="{{ Vite::asset('resources/images/brand/logo-uhi.webp') }}" alt="{{ config('app.name', 'Horizon') }}"
                 width="24" height="24" decoding="async" fetchpriority="high"
                 class="w-6 h-6 object-contain">
        </button>
    </div>

    {{-- Navigation --}}
    <div class="flex-1 min-h-0 overflow-y-auto custom-scroll">
        <nav class="py-3 px-2 space-y-0.5">

        {{-- Dashboard --}}
        <a href="{{ route('dashboard') }}" title="Dashboard"
            class="flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs('dashboard') ? 'sidebar-item-active' : 'sidebar-item' }}">
            <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
            </svg>
            <span x-show="!collapsed" class="truncate">Dashboard</span>
        </a>

        {{-- Kasir POS --}}
        @hasanyrole(['super_admin', 'admin', 'staff'])
        <a href="{{ route('retail.pos.index') }}" title="Kasir POS"
            class="flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs('retail.pos.*') ? 'sidebar-item-active' : 'sidebar-item' }}">
            <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
            </svg>
            <span x-show="!collapsed" class="truncate">Kasir POS</span>
        </a>
        @endhasanyrole

        {{-- ===== ADMIN / FINANCE MENU ===== --}}
        @hasanyrole(['admin', 'super_admin'])
            {{-- Master Data (Collapsible) --}}
            <div>
                <button @click="collapsed ? (collapsed=false, masterOpen=true) : masterOpen = !masterOpen"
                    class="w-full flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs($masterDataRoutes) ? 'sidebar-item-active' : 'sidebar-item' }}" title="Master Data">
                    <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4" />
                    </svg>
                    <span x-show="!collapsed" class="flex-1 text-left truncate">Master Data</span>
                    <svg aria-hidden="true" x-show="!collapsed" :class="masterOpen ? 'rotate-180' : ''"
                        class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div x-show="masterOpen && !collapsed" x-cloak
                    class="mt-0.5 ml-4 pl-4 border-l border-gray-200 space-y-0.5">
                    {{-- Institution --}}
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-2 py-1.5 mt-1">Institution</p>
                    <a href="{{ route('master-data.faculty.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.faculty.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Faculty
                    </a>
                    <a href="{{ route('master-data.study-program.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.study-program.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Study Program
                    </a>
                    <a href="{{ route('master-data.student-generation.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.student-generation.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Generation
                    </a>
                    <a href="{{ route('master-data.student-level.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.student-level.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Student Level
                    </a>

                    {{-- Item --}}
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-2 py-1.5 mt-2">Item</p>
                    <a href="{{ route('master-data.item-category.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.item-category.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Item Category
                    </a>
                    <a href="{{ route('master-data.item-type.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.item-type.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Item Type
                    </a>
                    <a href="{{ route('master-data.item-department.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.item-department.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Item Department
                    </a>
                    <a href="{{ route('master-data.item-size.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.item-size.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Item Size
                    </a>
                    <a href="{{ route('master-data.item.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.item.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Item SKU
                    </a>
                    <a href="{{ route('master-data.item-price.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.item-price.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Item Price
                    </a>

                    {{-- Other --}}
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider px-2 py-1.5 mt-2">Other</p>
                    <a href="{{ route('master-data.vendor.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('master-data.vendor.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Vendor
                    </a>
                </div>
            </div>

            {{-- Student (Collapsible) --}}
            <div>
                <button
                    @click="collapsed ? (collapsed=false, studentsOpen=true) : studentsOpen = !studentsOpen"
                    class="w-full flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs($studentsRoutes) ? 'sidebar-item-active' : 'sidebar-item' }}" title="Student">
                    <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    <span x-show="!collapsed" class="flex-1 text-left truncate">Student</span>
                    <svg aria-hidden="true" x-show="!collapsed" :class="studentsOpen ? 'rotate-180' : ''"
                        class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div x-show="studentsOpen && !collapsed" x-cloak
                    class="mt-0.5 ml-4 pl-4 border-l border-gray-200 space-y-0.5">
                    <a href="{{ route('finance.eligibility.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('finance.eligibility.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Eligibility
                    </a>
                    <a href="{{ route('students.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('students.*') && !request()->routeIs('students.generate-index') && !request()->routeIs('students.credentials') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Student Data
                    </a>
                    <a href="{{ route('students.generate-index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('students.generate-index') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Generate Account
                    </a>
                    <a href="{{ route('students.credentials') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('students.credentials') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Distribusi Kredensial
                    </a>
                </div>
            </div>

            {{-- Distribution (Collapsible) --}}
            <div>
                <button
                    @click="collapsed ? (collapsed=false, distributionOpen=true) : distributionOpen = !distributionOpen"
                    class="w-full flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs($distributionRoutes) ? 'sidebar-item-active' : 'sidebar-item' }}" title="Distribution">
                    <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span x-show="!collapsed" class="flex-1 text-left truncate">Distribution</span>
                    <svg aria-hidden="true" x-show="!collapsed" :class="distributionOpen ? 'rotate-180' : ''"
                        class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div x-show="distributionOpen && !collapsed" x-cloak
                    class="mt-0.5 ml-4 pl-4 border-l border-gray-200 space-y-0.5">
                    <a href="{{ route('distribution.entitlement.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('distribution.entitlement.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Entitlement
                    </a>
                    <a href="{{ route('distribution.size-events.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('distribution.size-events.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Event Ukuran
                    </a>
                    <a href="{{ route('distribution.size-monitor.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('distribution.size-monitor.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Size Monitor
                    </a>
                    <a href="{{ route('distribution.distribution-schedule.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('distribution.distribution-schedule.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Distribution Schedule
                    </a>
                    <a href="{{ route('distribution.scan.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('distribution.scan.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Scan Distribusi
                    </a>
                    <a href="{{ route('distribution.pickup-reminder.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('distribution.pickup-reminder.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Pickup Reminder
                    </a>
                </div>
            </div>

            {{-- Inventory (Collapsible) --}}
            <div>
                <button @click="collapsed ? (collapsed=false, inventoryOpen=true) : inventoryOpen = !inventoryOpen"
                    class="w-full flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs($inventoryRoutes) ? 'sidebar-item-active' : 'sidebar-item' }}" title="Inventory">
                    <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                    </svg>
                    <span x-show="!collapsed" class="flex-1 text-left truncate">Inventory</span>
                    <svg aria-hidden="true" x-show="!collapsed" :class="inventoryOpen ? 'rotate-180' : ''"
                        class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div x-show="inventoryOpen && !collapsed" x-cloak
                    class="mt-0.5 ml-4 pl-4 border-l border-gray-200 space-y-0.5">
                    <a href="{{ route('inventory.stock-receive.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('inventory.stock-receive.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Stock Receive
                    </a>
                    <a href="{{ route('inventory.stock-balance.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('inventory.stock-balance.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Stock Balance
                    </a>
                    <a href="{{ route('inventory.stock-movement.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('inventory.stock-movement.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Stock Movement
                    </a>
                    <a href="{{ route('inventory.stock-opname.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('inventory.stock-opname.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Stock Opname
                    </a>
                </div>
            </div>

            {{-- Reports (Collapsible) --}}
            <div>
                <button @click="collapsed ? (collapsed=false, reportsOpen=true) : reportsOpen = !reportsOpen"
                    class="w-full flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs($reportsRoutes) ? 'sidebar-item-active' : 'sidebar-item' }}" title="Reports">
                    <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span x-show="!collapsed" class="flex-1 text-left truncate">Reports</span>
                    <svg aria-hidden="true" x-show="!collapsed" :class="reportsOpen ? 'rotate-180' : ''"
                        class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div x-show="reportsOpen && !collapsed" x-cloak
                    class="mt-0.5 ml-4 pl-4 border-l border-gray-200 space-y-0.5">
                    <a href="{{ route('report.distribution-recap') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('report.distribution-recap*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Rekap Pembagian
                    </a>
                    <a href="{{ route('report.student-checklist') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('report.student-checklist*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Matriks Checklist
                    </a>
                    <a href="{{ route('report.gpm-cost') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('report.gpm-cost*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        GPM Cost
                    </a>
                </div>
            </div>

            {{-- Import Export (Collapsible) --}}
            <div>
                <button @click="collapsed ? (collapsed=false, importExportOpen=true) : importExportOpen = !importExportOpen"
                    class="w-full flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs($importExportRoutes) ? 'sidebar-item-active' : 'sidebar-item' }}" title="Import Export">
                    <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4" />
                    </svg>
                    <span x-show="!collapsed" class="flex-1 text-left truncate">Import Export</span>
                    <svg aria-hidden="true" x-show="!collapsed" :class="importExportOpen ? 'rotate-180' : ''"
                        class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div x-show="importExportOpen && !collapsed" x-cloak
                    class="mt-0.5 ml-4 pl-4 border-l border-gray-200 space-y-0.5">
                    <a href="{{ route('import.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('import.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Pusat Import
                    </a>
                    <a href="{{ route('report.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('report.index') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        Pusat Unduh
                    </a>
                </div>
            </div>

            @if(auth()->user()->hasRole('admin') && ! auth()->user()->hasRole('super_admin'))
                <div class="my-2 border-t border-gray-100"></div>
                <a href="{{ route('admin.user.index') }}" title="Kelola Akun"
                    class="flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs('admin.user.*') ? 'sidebar-item-active' : 'sidebar-item' }}">
                    <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    <span x-show="!collapsed" class="truncate">Kelola Akun</span>
                </a>
            @endif
        @endhasanyrole

        {{-- ===== STAFF ONLY ===== --}}
        @role('staff')
            <a href="{{ route('distribution.scan.index') }}" title="Scan Distribusi"
                class="flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs('distribution.scan.*') ? 'sidebar-item-active' : 'sidebar-item' }}">
                <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 4a4 4 0 014 4v2h2a2 2 0 012 2v7a2 2 0 01-2 2H6a2 2 0 01-2-2v-7a2 2 0 012-2h2V8a4 4 0 014-4zm0 2a2 2 0 00-2 2v2h4V8a2 2 0 00-2-2z" />
                </svg>
                <span x-show="!collapsed" class="truncate">Scan Distribusi</span>
            </a>
        @endrole

        {{-- ===== SUPER ADMIN ONLY ===== --}}
        @role('super_admin')
            <div class="my-2 border-t border-gray-100"></div>

            {{-- System (Collapsible) --}}
            <div>
                <button @click="collapsed ? (collapsed=false, systemOpen=true) : systemOpen = !systemOpen"
                    class="w-full flex items-center gap-3 px-2 py-2 rounded-lg text-sm {{ request()->routeIs($systemRoutes) ? 'sidebar-item-active' : 'sidebar-item' }}" title="System">
                    <svg aria-hidden="true" class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    <span x-show="!collapsed" class="flex-1 text-left truncate">System</span>
                    <svg aria-hidden="true" x-show="!collapsed" :class="systemOpen ? 'rotate-180' : ''"
                        class="w-4 h-4 flex-shrink-0 transition-transform duration-200" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div x-show="systemOpen && !collapsed" x-cloak
                    class="mt-0.5 ml-4 pl-4 border-l border-gray-200 space-y-0.5">
                    <a href="{{ route('admin.user.index') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('admin.user.*') ? 'text-primary-700 font-medium bg-primary-50' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        <svg aria-hidden="true" class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                        Kelola Akun
                    </a>
                    <a href="{{ route('system.smtp.show') }}"
                        class="flex items-center gap-2 px-2 py-1.5 rounded-md text-sm {{ request()->routeIs('system.smtp*') ? 'bg-primary-50 text-primary-700 font-medium' : 'text-gray-600 hover:text-gray-800 hover:bg-gray-50' }} transition-colors">
                        <svg aria-hidden="true" class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        Pengaturan SMTP
                    </a>
                </div>
            </div>
        @endrole

        </nav>
    </div>

    {{-- Bottom: User Info --}}
    <div class="flex-shrink-0 border-t border-gray-100 p-3 bg-white sticky bottom-0 z-10">
        <div class="relative">
            <button @click="userMenuOpen = !userMenuOpen"
                class="w-full flex items-center gap-3 px-2 py-2 rounded-lg hover:bg-gray-50 transition-colors">
                {{-- Avatar --}}
                <div
                    class="w-8 h-8 bg-primary-700 rounded-full flex items-center justify-center flex-shrink-0 text-white text-xs font-bold uppercase">
                    {{ substr(Auth::user()->name, 0, 2) }}
                </div>
                <div x-show="!collapsed" class="flex-1 text-left min-w-0">
                    <p class="text-sm font-medium text-gray-800 truncate">{{ Auth::user()->name }}</p>
                    <p class="text-xs text-gray-500 truncate capitalize">
                        {{ Auth::user()->getRoleNames()->first() ?? 'user' }}</p>
                </div>
                <svg aria-hidden="true" x-show="!collapsed" class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none"
                    viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M8 9l4-4 4 4m0 6l-4 4-4-4" />
                </svg>
            </button>

            {{-- User Dropdown --}}
            <div x-show="userMenuOpen" @click.away="userMenuOpen = false"
                x-transition:enter="transition ease-out duration-100"
                x-transition:enter-start="opacity-0 transform scale-95"
                x-transition:enter-end="opacity-100 transform scale-100"
                :class="collapsed ? 'fixed bottom-2 left-[72px] w-56' : 'absolute bottom-full left-0 right-0 mb-1'"
                class="bg-white rounded-lg border border-gray-200 shadow-lg py-1 z-50">
                <a href="{{ route('profile.edit') }}"
                    class="flex items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 transition-colors">
                    <svg aria-hidden="true" class="w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                    My Profile
                </a>
                <div class="border-t border-gray-100 my-1"></div>
                <a href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit()"
                    class="w-full flex items-center gap-2 px-3 py-3 text-sm text-red-600 hover:bg-red-50 transition-colors">
                    <svg aria-hidden="true" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                    Logout
                </a>
            </div>
        </div>
    </div>

</aside>

{{-- Mobile backdrop --}}
<div x-data="{}" @toggle-sidebar.window="$el.classList.toggle('hidden')"
    @click="$dispatch('toggle-sidebar')" class="fixed inset-0 bg-black/50 z-20 hidden lg:hidden cursor-pointer"></div>
