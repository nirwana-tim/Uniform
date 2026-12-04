<x-app-layout>
    <x-page-header title="Stock Opname">
        <x-slot name="actions">
            <button type="button" x-data="" @click="$dispatch('open-modal', 'export-stock-loss')" class="inline-flex items-center gap-1.5 px-3 py-2 border border-red-300 text-red-700 hover:bg-red-50 rounded-md text-xs font-semibold uppercase tracking-widest transition">
                Susut Stok (Loss)
            </button>
            <a href="{{ route('templates.download', 'stock_opname') }}" class="inline-flex items-center gap-1.5 px-3 py-2 border border-gray-300 rounded-md text-xs font-semibold text-gray-700 uppercase tracking-widest hover:bg-gray-50 transition">
                <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
                Download Template
            </a>
            <button type="button" x-data="" @click="$dispatch('open-modal', 'import-stock-opname')" class="inline-flex items-center gap-1.5 px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-md font-semibold text-xs uppercase tracking-widest transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                </svg>
                Import Stock Opname
            </button>
            <a href="{{ route('inventory.stock-opname.create') }}" class="inline-flex items-center px-4 py-2 bg-primary-700 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-primary-800 focus:bg-primary-800 active:bg-primary-900 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 transition ease-in-out duration-150">{{ __('+ Buat Batch Baru') }}</a>
        </x-slot>
    </x-page-header>

    <div>
        <div>
            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
                <div class="p-6 text-gray-900">

                    <div x-data="serverTable('{{ route('inventory.stock-opname.index') }}')">

                        <div class="mb-4">
                            <input type="text"
                                   x-model="search"
                                   @input.debounce.300ms="page=1; fetchData()"
                                   placeholder="Search..."
                                   class="w-72 border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">No</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Reference</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Period</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Created By</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                                    </tr>
                                </thead>
                                <tbody x-html="tableHtml" class="bg-white divide-y divide-gray-200">
                                    @include('inventory.stock-opname._table')
                                </tbody>
                            </table>
                            <div x-html="paginationHtml" class="mt-4">
                                @component('components.alpine-pagination', ['paginator' => $batches])@endcomponent
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <x-import-modal
        name="import-stock-opname"
        type="stock_opname"
        template-type="stock_opname"
        title="Import Stock Opname"
        description="Upload file Excel hasil opname stok fisik untuk dicocokkan dengan stok sistem."
    />

    <x-modal name="export-stock-loss" maxWidth="md" focusable>
        <form action="{{ route('report.loss') }}" method="GET" class="p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-semibold text-gray-900">Export Laporan Susut Stok (Loss)</h3>
                <button type="button" x-on:click="$dispatch('close-modal', 'export-stock-loss')" class="text-gray-400 hover:text-gray-600">&times;</button>
            </div>
            <div>
                <label for="loss_period" class="block text-sm font-medium text-gray-700 mb-1">Opname Period</label>
                <select id="loss_period" name="period" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
                    <option value="">{{ blank($opnamePeriods ?? []) ? '-' : 'All' }}</option>
                    @foreach($opnamePeriods ?? [] as $p)
                        <option value="{{ $p }}">{{ $p }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="loss_category" class="block text-sm font-medium text-gray-700 mb-1">Category</label>
                <select id="loss_category" name="category" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
                    <option value="">Semua Kategori</option>
                    @foreach($categories ?? [] as $cat)
                        <option value="{{ $cat->code }}">{{ $cat->label }} ({{ $cat->code }})</option>
                    @endforeach
                </select>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" x-on:click="$dispatch('close-modal', 'export-stock-loss')" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-medium hover:bg-red-700">
                    Download Excel
                </button>
            </div>
        </form>
    </x-modal>
</x-app-layout>
