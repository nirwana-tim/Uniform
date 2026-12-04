<x-app-layout>
    <x-page-header title="Pusat Unduh Laporan" subtitle="Download seluruh laporan Excel distribusi, stok gudang, ukuran, dan keuangan dari satu halaman, atau buka masing-masing modul terkait.">
        <x-slot name="breadcrumb">
            <span class="text-gray-800 font-medium">Pusat Unduh Laporan</span>
        </x-slot>
        <x-slot name="actions">
            <a href="#bagian-distribusi" class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs font-medium text-gray-700 hover:bg-gray-50 transition">Distribusi &amp; Ukuran</a>
            <a href="#bagian-inventaris" class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs font-medium text-gray-700 hover:bg-gray-50 transition">Inventaris &amp; Gudang</a>
            <a href="#bagian-keuangan" class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs font-medium text-gray-700 hover:bg-gray-50 transition">Keuangan &amp; Analitik</a>
        </x-slot>
    </x-page-header>

    <div class="space-y-8">
        {{-- Bagian 1: Distribusi & Ukuran Mahasiswa --}}
        <section id="bagian-distribusi" class="space-y-4">
            <div class="flex items-center justify-between border-b border-gray-200 pb-2">
                <div>
                    <h2 class="text-base font-semibold text-gray-900">1. Laporan Distribusi &amp; Ukuran Mahasiswa</h2>
                    <p class="text-xs text-gray-500">Rekap pengambilan seragam, status kelengkapan mahasiswa, dan kebutuhan ukuran vendor (juga tersedia langsung di modul Distribusi).</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                {{-- Distribusi --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-3 mb-3">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-semibold text-gray-900">Distribution</h3>
                                    <p class="text-xs text-gray-500">Item distribution recap per period.</p>
                                </div>
                            </div>
                            <a href="{{ route('distribution.distribution-schedule.index') }}" class="text-xs font-medium text-primary-700 hover:underline whitespace-nowrap">Jadwal &rarr;</a>
                        </div>
                    </div>
                    <form action="{{ route('report.distribution') }}" method="GET" class="space-y-3 mt-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Period</label>
                            <select name="period" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
                                <option value="">{{ blank($periods) ? '-' : 'All' }}</option>
                                @foreach($periods as $p)
                                    <option value="{{ $p }}">{{ $p }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="w-full bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium inline-flex items-center justify-center transition">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            Download Excel
                        </button>
                    </form>
                </div>

                {{-- Rekap Ukuran --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-3 mb-3">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-semibold text-gray-900">Size Recap</h3>
                                    <p class="text-xs text-gray-500">Student size recap (for vendor ordering input).</p>
                                </div>
                            </div>
                            <a href="{{ route('distribution.size-monitor.index') }}" class="text-xs font-medium text-primary-700 hover:underline whitespace-nowrap">Size Monitor &rarr;</a>
                        </div>
                    </div>
                    <form action="{{ route('report.size-recap') }}" method="GET" class="space-y-3 mt-2">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Generation</label>
                                <select name="generation_id" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
                                    <option value="">All Generations</option>
                                    @foreach($generations as $level)
                                        <option value="{{ $level->id }}">{{ $level->label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Study Program</label>
                                <select name="study_program_id" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
                                    <option value="">All Study Programs</option>
                                    @foreach($studyPrograms as $prodi)
                                        <option value="{{ $prodi->id }}">{{ $prodi->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <button type="submit" class="w-full bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium inline-flex items-center justify-center transition">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            Download Excel
                        </button>
                    </form>
                </div>

                {{-- Rekap Pembagian SY --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div class="flex items-start gap-3 mb-4">
                        <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                            <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base font-semibold text-gray-900">Rekap Pembagian</h3>
                            <p class="text-xs text-gray-500 mt-0.5">Distribution recap: eligible, received, and remaining per study program.</p>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('report.distribution-recap') }}" class="flex-1 bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium inline-flex items-center justify-center transition">
                            View Recap
                        </a>
                        <a href="{{ route('report.distribution-recap', ['export' => 1]) }}" class="px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-sm font-medium transition">
                            Excel
                        </a>
                    </div>
                </div>

                {{-- Matriks Checklist Seragam Mahasiswa --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div class="flex items-start gap-3 mb-4">
                        <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                            <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base font-semibold text-gray-900">Matriks Checklist Mahasiswa</h3>
                            <p class="text-xs text-gray-500 mt-0.5">Ceklis kelengkapan pengambilan seragam per mahasiswa (&#10003; / &mdash; / Lengkap / Sebagian / Belum Ambil).</p>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <a href="{{ route('report.student-checklist') }}" class="flex-1 bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium text-center transition">
                            Lihat Matriks
                        </a>
                        <a href="{{ route('report.student-checklist', ['export' => 1]) }}" class="px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-sm font-medium transition">
                            Excel
                        </a>
                    </div>
                </div>
            </div>
        </section>

        {{-- Bagian 2: Inventaris & Gudang --}}
        <section id="bagian-inventaris" class="space-y-4">
            <div class="flex items-center justify-between border-b border-gray-200 pb-2">
                <div>
                    <h2 class="text-base font-semibold text-gray-900">2. Laporan Inventaris &amp; Gudang</h2>
                    <p class="text-xs text-gray-500">Laporan saldo stok, mutasi kartu stok, pengeluaran per ukuran, stock opname, dan susut stok (juga tersedia di masing-masing menu Inventory).</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                {{-- Stok Inventaris --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-2 mb-3">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-semibold text-gray-900">Stock Inventory</h3>
                                    <p class="text-xs text-gray-500">Current stock, total in &amp; out.</p>
                                </div>
                            </div>
                            <a href="{{ route('inventory.stock-balance.index') }}" class="text-xs font-medium text-primary-700 hover:underline whitespace-nowrap">Balance &rarr;</a>
                        </div>
                    </div>
                    <form action="{{ route('report.stock') }}" method="GET" class="space-y-3 mt-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Category</label>
                            <select name="category" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
                                <option value="">All Categories</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->code }}">{{ $cat->label }} ({{ $cat->code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="w-full bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium inline-flex items-center justify-center transition">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            Download Excel
                        </button>
                    </form>
                </div>

                {{-- Inventory Summary --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-2 mb-3">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-semibold text-gray-900">Inventory (Summary)</h3>
                                    <p class="text-xs text-gray-500">All-in-one stock summary.</p>
                                </div>
                            </div>
                            <a href="{{ route('inventory.stock-balance.index') }}" class="text-xs font-medium text-primary-700 hover:underline whitespace-nowrap">Balance &rarr;</a>
                        </div>
                    </div>
                    <form action="{{ route('report.inventory') }}" method="GET" class="mt-2">
                        <button type="submit" class="w-full bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium inline-flex items-center justify-center transition">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            Download Excel
                        </button>
                    </form>
                </div>

                {{-- Kartu Stok --}}
                <div id="stock-card" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-2 mb-3">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 8v2m0 4v2m-4-6v2m0 4v2M4 6h2m4 0h2m4 0h2M4 18h16a2 2 0 002-2V8a2 2 0 00-2-2H4a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-semibold text-gray-900">Stock Card</h3>
                                    <p class="text-xs text-gray-500">Stock movement history (IN/OUT) per item.</p>
                                </div>
                            </div>
                            <a href="{{ route('inventory.stock-movement.index') }}" class="text-xs font-medium text-primary-700 hover:underline whitespace-nowrap">Movement &rarr;</a>
                        </div>
                    </div>
                    <form action="{{ route('report.stock-card') }}" method="GET" class="space-y-2 mt-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Item Code</label>
                            <select name="item_code" required class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
                                <option value="">{{ blank($items) ? '-' : 'Select Item' }}</option>
                                @foreach($items as $code)
                                    <option value="{{ $code }}">{{ $code }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">From</label>
                                <input type="date" name="start_date" class="block w-full border-gray-300 rounded-lg shadow-sm text-xs">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">To</label>
                                <input type="date" name="end_date" class="block w-full border-gray-300 rounded-lg shadow-sm text-xs">
                            </div>
                        </div>
                        <button type="submit" class="w-full bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium inline-flex items-center justify-center transition">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            Download Excel
                        </button>
                    </form>
                </div>

                {{-- Stock Out by Size Summary --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-2 mb-3">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-semibold text-gray-900">Stock Out per Ukuran</h3>
                                    <p class="text-xs text-gray-500">Matriks pengeluaran stok (Distribusi + POS) per ukuran.</p>
                                </div>
                            </div>
                            <a href="{{ route('inventory.stock-movement.index') }}" class="text-xs font-medium text-primary-700 hover:underline whitespace-nowrap">Movement &rarr;</a>
                        </div>
                    </div>
                    <form action="{{ route('report.stock-out-by-size') }}" method="GET" class="space-y-2 mt-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Kategori</label>
                            <select name="category" class="block w-full border-gray-300 rounded-lg shadow-sm text-sm">
                                <option value="">Semua Kategori</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->code }}">{{ $cat->label }} ({{ $cat->code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Dari</label>
                                <input type="date" name="start_date" class="block w-full border-gray-300 rounded-lg shadow-sm text-xs">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Sampai</label>
                                <input type="date" name="end_date" class="block w-full border-gray-300 rounded-lg shadow-sm text-xs">
                            </div>
                        </div>
                        <button type="submit" class="w-full bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium inline-flex items-center justify-center transition">
                            Download Excel
                        </button>
                    </form>
                </div>

                {{-- Stock Opname --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-2 mb-3">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-semibold text-gray-900">Stock Opname</h3>
                                    <p class="text-xs text-gray-500">Opname result: system stock vs physical count.</p>
                                </div>
                            </div>
                            <a href="{{ route('inventory.stock-opname.index') }}" class="text-xs font-medium text-primary-700 hover:underline whitespace-nowrap">Opname &rarr;</a>
                        </div>
                    </div>
                    <form action="{{ route('report.stock-opname') }}" method="GET" class="space-y-3 mt-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Opname Batch</label>
                            <select name="stock_opname_id" required class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
                                <option value="">{{ blank($stockOpnames) ? '-' : 'Select Period' }}</option>
                                @foreach($stockOpnames as $id => $period)
                                    <option value="{{ $id }}">{{ $period }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="w-full bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium inline-flex items-center justify-center transition">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            Download Excel
                        </button>
                    </form>
                </div>

                {{-- Susut Stok --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-2 mb-3">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0 w-10 h-10 bg-red-50 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-semibold text-gray-900">Stock Loss</h3>
                                    <p class="text-xs text-gray-500">Loss/gain recap from stock opname per category.</p>
                                </div>
                            </div>
                            <a href="{{ route('inventory.stock-opname.index') }}" class="text-xs font-medium text-primary-700 hover:underline whitespace-nowrap">Opname &rarr;</a>
                        </div>
                    </div>
                    <form action="{{ route('report.loss') }}" method="GET" class="space-y-3 mt-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Opname Period</label>
                            <select name="period" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-red-500 focus:border-red-500 text-sm">
                                <option value="">{{ blank($opnamePeriods) ? '-' : 'All' }}</option>
                                @foreach($opnamePeriods as $p)
                                    <option value="{{ $p }}">{{ $p }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="w-full bg-red-600 text-white hover:bg-red-700 rounded-lg px-4 py-2 text-sm font-medium inline-flex items-center justify-center transition">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            Download Excel
                        </button>
                    </form>
                </div>
            </div>
        </section>

        {{-- Bagian 3: Keuangan & Analitik --}}
        <section id="bagian-keuangan" class="space-y-4">
            <div class="flex items-center justify-between border-b border-gray-200 pb-2">
                <div>
                    <h2 class="text-base font-semibold text-gray-900">3. Laporan Keuangan &amp; Analitik</h2>
                    <p class="text-xs text-gray-500">Analisis Gross Profit Margin (GPM) dan dashboard grafik penjualan &amp; valuasi stok.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                {{-- GPM --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-start justify-between gap-2 mb-3">
                            <div class="flex items-center gap-3">
                                <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-semibold text-gray-900">GPM / Gross Profit</h3>
                                    <p class="text-xs text-gray-500">Gross profit &amp; margin per item atau semua item.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <form action="{{ route('report.gpm') }}" method="GET" class="space-y-3 mt-2">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Periode</label>
                                <select name="period" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-xs">
                                    <option value="">{{ blank($periods) ? '-' : 'Semua Periode' }}</option>
                                    @foreach($periods as $p)
                                        <option value="{{ $p }}">{{ $p }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Kategori</label>
                                <select name="category" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-xs">
                                    <option value="">Semua Kategori</option>
                                    @foreach($categories as $cat)
                                        <option value="{{ $cat->code }}">{{ $cat->label }} ({{ $cat->code }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-700 mb-1">Barang / Item (Opsional)</label>
                            <select name="item_code" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-xs">
                                <option value="">Semua Barang</option>
                                @foreach($items as $code)
                                    <option value="{{ $code }}">{{ $code }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Dari Tanggal</label>
                                <input type="date" name="start_date" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Sampai Tanggal</label>
                                <input type="date" name="end_date" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-xs">
                            </div>
                        </div>

                        <div class="flex gap-2 pt-1">
                            <button type="submit" class="flex-1 bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-3 py-2 text-xs font-medium inline-flex items-center justify-center transition-colors">
                                <svg class="w-3.5 h-3.5 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                </svg>
                                Download Excel
                            </button>
                            <button type="submit" formaction="{{ route('report.gpm-cost') }}" class="px-3 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-xs font-medium inline-flex items-center justify-center transition-colors">
                                Lihat Web &rarr;
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Sales & Stock Analytics --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-start gap-3 mb-4">
                            <div class="flex-shrink-0 w-10 h-10 bg-primary-50 rounded-lg flex items-center justify-center">
                                <svg class="w-5 h-5 text-primary-700" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base font-semibold text-gray-900">Sales Analytics</h3>
                                <p class="text-xs text-gray-500 mt-0.5">Interactive charts: unit sold, revenue trend, and stock valuation.</p>
                            </div>
                        </div>
                    </div>
                    <a href="{{ route('dashboard') }}" class="w-full bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium inline-flex items-center justify-center transition">
                        Buka Dashboard
                    </a>
                </div>
            </div>
        </section>
    </div>
</x-app-layout>
