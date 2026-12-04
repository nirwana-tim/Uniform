<x-app-layout>
    <x-page-header title="Stock Movement History">
        <x-slot name="actions">
            <button type="button" x-data="" @click="$dispatch('open-modal', 'export-stock-out-size')"
                class="inline-flex items-center px-3 py-2 border border-gray-300 text-gray-700 rounded-md font-semibold text-xs uppercase tracking-widest hover:bg-gray-50 transition">
                Stock Out per Ukuran
            </button>
            <button type="button" x-data="" @click="$dispatch('open-modal', 'export-stock-card')"
                class="inline-flex items-center px-4 py-2 border border-primary-500 text-primary-700 rounded-md font-semibold text-xs uppercase tracking-widest hover:bg-primary-50 transition">
                Export Stock Card
            </button>
        </x-slot>
    </x-page-header>

    <div>
        <div>
            <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
                <div class="p-6 text-gray-900">

                    <div x-data="serverTable('{{ route('inventory.stock-movement.index') }}')">

                        <div class="mb-4 space-y-3">
                            <div class="flex flex-wrap items-center gap-3">
                                <input type="text"
                                       x-model="search"
                                       @input.debounce.300ms="page=1; fetchData()"
                                       placeholder="Search item..."
                                       class="w-full sm:w-56 border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <select x-model="type" @change="page=1; fetchData()"
                                    class="w-full sm:w-32 border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">All Types</option>
                                    <option value="IN">IN</option>
                                    <option value="OUT">OUT</option>
                                </select>
                                <input type="date" x-model="startDate" @change="page=1; fetchData()"
                                    class="w-full sm:w-40 border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                <input type="date" x-model="endDate" @change="page=1; fetchData()"
                                    class="w-full sm:w-40 border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">No</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Item</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Variant</th>
                                        <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Qty</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">HPP</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Reference</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Notes</th>
                                    </tr>
                                </thead>
                                <tbody x-html="tableHtml" class="bg-white divide-y divide-gray-200">
                                    @include('inventory.stock-movement._table')
                                </tbody>
                            </table>
                            <div x-html="paginationHtml" class="mt-4">
                                @component('components.alpine-pagination', ['paginator' => $movements])@endcomponent
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <x-modal name="export-stock-card" maxWidth="md" focusable>
        <form action="{{ route('report.stock-card') }}" method="GET" class="p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-semibold text-gray-900">Export Stock Card (Kartu Stok)</h3>
                <button type="button" x-on:click="$dispatch('close-modal', 'export-stock-card')" class="text-gray-400 hover:text-gray-600">&times;</button>
            </div>
            <div>
                <label for="sc_item_code" class="block text-sm font-medium text-gray-700 mb-1">Item Code *</label>
                <select id="sc_item_code" name="item_code" required class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
                    <option value="">{{ blank($items ?? []) ? '-' : 'Select Item' }}</option>
                    @foreach($items ?? [] as $item)
                        <option value="{{ $item->code }}">{{ $item->code }} - {{ $item->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="sc_start_date" class="block text-xs font-medium text-gray-700 mb-1">From</label>
                    <input id="sc_start_date" type="date" name="start_date" class="block w-full border-gray-300 rounded-lg shadow-sm text-sm focus:ring-primary-500 focus:border-primary-500">
                </div>
                <div>
                    <label for="sc_end_date" class="block text-xs font-medium text-gray-700 mb-1">To</label>
                    <input id="sc_end_date" type="date" name="end_date" class="block w-full border-gray-300 rounded-lg shadow-sm text-sm focus:ring-primary-500 focus:border-primary-500">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" x-on:click="$dispatch('close-modal', 'export-stock-card')" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 bg-primary-700 text-white rounded-lg text-sm font-medium hover:bg-primary-800">
                    Download Excel
                </button>
            </div>
        </form>
    </x-modal>

    <x-modal name="export-stock-out-size" maxWidth="md" focusable>
        <form action="{{ route('report.stock-out-by-size') }}" method="GET" class="p-6 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-semibold text-gray-900">Export Stock Out per Ukuran</h3>
                <button type="button" x-on:click="$dispatch('close-modal', 'export-stock-out-size')" class="text-gray-400 hover:text-gray-600">&times;</button>
            </div>
            <div>
                <label for="sos_category" class="block text-sm font-medium text-gray-700 mb-1">Kategori</label>
                <select id="sos_category" name="category" class="block w-full border-gray-300 rounded-lg shadow-sm focus:ring-primary-500 focus:border-primary-500 text-sm">
                    <option value="">Semua Kategori</option>
                    @foreach($categories ?? [] as $cat)
                        <option value="{{ $cat->code }}">{{ $cat->label }} ({{ $cat->code }})</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="sos_start_date" class="block text-xs font-medium text-gray-700 mb-1">Dari</label>
                    <input id="sos_start_date" type="date" name="start_date" class="block w-full border-gray-300 rounded-lg shadow-sm text-sm focus:ring-primary-500 focus:border-primary-500">
                </div>
                <div>
                    <label for="sos_end_date" class="block text-xs font-medium text-gray-700 mb-1">Sampai</label>
                    <input id="sos_end_date" type="date" name="end_date" class="block w-full border-gray-300 rounded-lg shadow-sm text-sm focus:ring-primary-500 focus:border-primary-500">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" x-on:click="$dispatch('close-modal', 'export-stock-out-size')" class="px-4 py-2 border border-gray-300 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 bg-primary-700 text-white rounded-lg text-sm font-medium hover:bg-primary-800">
                    Download Excel
                </button>
            </div>
        </form>
    </x-modal>
</x-app-layout>
