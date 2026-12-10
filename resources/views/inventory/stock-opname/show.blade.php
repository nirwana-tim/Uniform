<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Detail Stock Opname') }}</h2>
            <div class="flex items-center gap-2">
                <a href="{{ route('report.stock-opname', ['stock_opname_id' => $batch->id]) }}" class="inline-flex items-center px-4 py-2 bg-primary-700 text-white hover:bg-primary-800 rounded-lg text-sm font-medium transition ease-in-out duration-150">
                    Download Excel
                </a>
                <a href="{{ route('inventory.stock-opname.index') }}" class="inline-flex items-center px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-sm font-medium transition ease-in-out duration-150">
                    {{ __('Back') }}
                </a>
            </div>
        </div>
    </x-slot>

    <div>
        <div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6 text-gray-900">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div x-data="{ editingRef: {{ $errors->has('reference_number') ? 'true' : 'false' }} }">
                            <div class="flex items-center gap-2">
                                <p class="text-sm text-gray-500">Reference Number</p>
                                @if($batch->status !== 'approved')
                                    <button type="button"
                                            x-show="!editingRef"
                                            @click="editingRef = true"
                                            class="text-xs font-medium text-primary-700 hover:underline">
                                        Edit
                                    </button>
                                @endif
                            </div>
                            <p x-show="!editingRef" class="font-semibold">{{ $batch->reference_number }}</p>
                            @if($batch->status !== 'approved')
                                <form x-show="editingRef" x-cloak
                                      action="{{ route('inventory.stock-opname.update-reference', $batch) }}"
                                      method="POST"
                                      class="mt-1 space-y-2">
                                    @csrf
                                    @method('PATCH')
                                    <div class="flex items-center gap-2">
                                        <input type="text"
                                               name="reference_number"
                                               value="{{ old('reference_number', $batch->reference_number) }}"
                                               required
                                               class="block w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                        <button type="submit"
                                                class="px-3 py-1.5 bg-primary-700 text-white hover:bg-primary-800 rounded-lg text-xs font-medium flex-shrink-0">
                                            Simpan
                                        </button>
                                        <button type="button"
                                                @click="editingRef = false"
                                                class="px-3 py-1.5 border border-gray-300 text-gray-700 hover:bg-gray-50 rounded-lg text-xs font-medium flex-shrink-0">
                                            Batal
                                        </button>
                                    </div>
                                    <x-input-error :messages="$errors->get('reference_number')" />
                                </form>
                            @endif
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Status</p>
                            @if($batch->status === 'draft')
                                <x-badge type="neutral">Draft</x-badge>
                            @elseif($batch->status === 'counted')
                                <x-badge type="warning">Counted</x-badge>
                            @elseif($batch->status === 'approved')
                                <x-badge type="success">Approved</x-badge>
                            @else
                                <x-badge type="neutral">{{ ucfirst($batch->status) }}</x-badge>
                            @endif
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Period</p>
                            <p class="font-semibold">{{ $batch->period }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Opname Date</p>
                            <p class="font-semibold">{{ $batch->opname_date->format('d/m/Y') }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Created By</p>
                            <p class="font-semibold">{{ $batch->creator->name ?? '-' }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Notes</p>
                            <p class="font-semibold">{{ $batch->notes ?? '-' }}</p>
                        </div>
                    </div>
                </div>
            </div>

            @if(session('total_imported'))
                <x-alert type="info" :auto-dismiss="true">
                    Total baris hasil stock opname yang berhasil diimpor: <strong>{{ number_format((int) session('total_imported')) }}</strong> item.
                </x-alert>
            @endif

            @if($batch->status === 'draft')
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                    <div class="p-6 text-gray-900">
                        <h3 class="text-lg font-semibold mb-4">Upload Stock Opname Data</h3>
                        <form action="{{ route('inventory.stock-opname.upload', $batch) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-gray-700 mb-2">File Excel (xlsx/xls/csv)</label>
                                <input type="file" name="opname_file" accept=".xlsx,.xls,.csv" required
                                    class="block w-full text-sm text-gray-900 border border-gray-300 rounded-md cursor-pointer focus:outline-none focus:ring-2 focus:ring-primary-500">
                                <x-input-error :messages="$errors->get('opname_file')" class="mt-2" />
                                <p class="mt-1 text-sm text-gray-500">Format: Item Code * | Size * | Physical Qty *</p>
                            </div>
                            <button type="submit" class="inline-flex items-center px-4 py-2 bg-primary-700 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-primary-800 focus:bg-primary-800 active:bg-primary-900 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 transition ease-in-out duration-150">
                                Upload
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            @if($batch->status === 'counted' || $batch->status === 'approved')
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                    <div class="p-6 text-gray-900">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-lg font-semibold">Detail Items & Variance</h3>
                            @if($batch->status === 'counted')
                                <form action="{{ route('inventory.stock-opname.approve', $batch) }}" method="POST" onsubmit="return confirm('Are you sure you want to approve this stock opname? Adjustments will be created automatically.')">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center px-4 py-2 bg-green-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-700 focus:bg-green-700 active:bg-green-800 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 transition ease-in-out duration-150">
                                        Approve & Create Adjustment
                                    </button>
                                </form>
                            @endif
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">No</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Item</th>
<th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Size</th>
                                         <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">System Stock</th>
                                         <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Physical Stock</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Variance</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Notes</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    @forelse($batch->items as $index => $item)
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $index + 1 }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">{{ $item->item->name ?? '-' }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $item->variant->size ?? '-' }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-right">{{ $item->system_quantity }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-right">{{ $item->physical_quantity }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-semibold
                                                {{ $item->variance > 0 ? 'text-green-600' : ($item->variance < 0 ? 'text-red-600' : 'text-gray-500') }}">
                                                {{ $item->variance > 0 ? '+' : '' }}{{ $item->variance }}
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $item->notes ?? '-' }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500">No item data yet.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            @if($batch->status === 'approved' && $batch->adjustments->count() > 0)
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-900">
                        <h3 class="text-lg font-semibold mb-4">Adjustment History</h3>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">No</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Quantity</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Reason</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Approved By</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    @foreach($batch->adjustments as $index => $adjustment)
                                        <tr>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $index + 1 }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                @if(in_array($adjustment->type, ['surplus', 'IN'], true))
                                                    <x-badge type="success">Surplus (IN)</x-badge>
                                                @else
                                                    <x-badge type="danger">Shortage (OUT)</x-badge>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-right font-semibold">{{ $adjustment->quantity }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $adjustment->reason }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $adjustment->approver->name ?? '-' }}</td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $adjustment->approved_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
