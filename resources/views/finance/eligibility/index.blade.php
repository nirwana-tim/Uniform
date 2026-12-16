<x-app-layout>
    <x-page-header
        title="Eligibility per Periode SY"
        subtitle="Kelola status kelayakan pembayaran mahasiswa per Tahun Ajaran (SY) tanpa menimpa riwayat semester sebelumnya."
    >
        <x-slot name="actions">
            <a href="{{ route('templates.download', 'dp_lunas') }}" class="inline-flex items-center gap-1.5 px-3 py-2 border border-gray-300 rounded-md text-xs font-semibold text-gray-700 uppercase tracking-widest hover:bg-gray-50 transition">
                <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Download Template
            </a>
            <button type="button" x-data="" @click="$dispatch('open-modal', 'import-eligibility')" class="inline-flex items-center gap-1.5 px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-md font-semibold text-xs uppercase tracking-widest transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                Import Eligibility / DP Lunas
            </button>
        </x-slot>
    </x-page-header>

    <div>
        <div>
            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
                <div class="p-6 text-gray-900">

                    <div x-data="serverTable('{{ route('finance.eligibility.index') }}', { period: @js($period ?? ''), studentLevel: @js($studentLevel ?? '') })">

                        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                            <div class="flex flex-wrap items-center gap-3">
                                <input type="text"
                                       x-model="search"
                                       @input.debounce.300ms="page=1; fetchData()"
                                       placeholder="Search by name or NIM..."
                                       class="w-72 border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">

                                <div class="flex items-center gap-2">
                                    <label class="text-xs font-medium text-gray-600 uppercase">Periode SY:</label>
                                    <select x-model="period"
                                            @change="page=1; fetchData()"
                                            @if(empty($periods)) disabled @endif
                                            class="border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm disabled:bg-gray-50 disabled:text-gray-500">
                                        @if(empty($periods))
                                            <option value="">-</option>
                                        @else
                                            @foreach($periods as $p)
                                                <option value="{{ $p }}" @selected($period === $p)>{{ $p }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>

                                <div class="flex items-center gap-2">
                                    <label class="text-xs font-medium text-gray-600 uppercase">Level:</label>
                                    <select x-model="studentLevel"
                                            @change="page=1; fetchData()"
                                            class="border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                        <option value="">Semua / Level Aktif</option>
                                        @foreach($studentLevels ?? [] as $lvl)
                                            <option value="{{ $lvl->kode }}" @selected(($studentLevel ?? '') === $lvl->kode)>
                                                {{ $lvl->kode }} ({{ $lvl->deskripsi }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <a :href="'{{ route('report.distribution-recap') }}' + (period ? '?period=' + encodeURIComponent(period) : '')"
                                   class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-xs font-medium transition">
                                    Rekap Pembagian SY &rarr;
                                </a>
                                <a :href="'{{ route('distribution.distribution-schedule.index') }}' + (period ? '?period=' + encodeURIComponent(period) : '')"
                                   class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-gray-300 text-gray-700 hover:bg-gray-50 rounded-lg text-xs font-medium transition">
                                    Jadwal Distribusi SY &rarr;
                                </a>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">No</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">NIM</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Student Name</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Study Program</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Periode SY</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Eligibility</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Payment Status</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                                    </tr>
                                </thead>
                                <tbody x-html="tableHtml" class="bg-white divide-y divide-gray-200">
                                    @include('finance.eligibility._table')
                                </tbody>
                            </table>
                            <div x-html="paginationHtml" class="mt-4">
                                @component('components.alpine-pagination', ['paginator' => $students])@endcomponent
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <x-import-modal
        name="import-eligibility"
        type="eligibility"
        template-type="dp_lunas"
        title="Import Status Kelayakan (DP Lunas)"
        description="Upload file Excel data status kelayakan DP Lunas mahasiswa per Periode SY."
    />
</x-app-layout>
