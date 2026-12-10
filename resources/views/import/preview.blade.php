<x-app-layout>
    @php
        $moduleRoutes = [
            'student' => route('students.index'),
            'eligibility' => route('finance.eligibility.index'),
            'item' => route('master-data.item.index'),
            'item_price' => route('master-data.item-price.index'),
            'entitlement' => route('distribution.entitlement.index'),
            'stock_receive' => route('inventory.stock-receive.index'),
            'stock_opname' => route('inventory.stock-opname.index'),
        ];
        $backUrl = $moduleRoutes[$importType] ?? route('dashboard');
    @endphp

    <div>
        <div class="space-y-6">

            <div class="flex items-center justify-between">
                <x-page-header title="Preview Import" />
                <a href="{{ $backUrl }}"
                   class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-300 transition">
                    {{ __('← Kembali ke Halaman Utama') }}
                </a>
            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">

                    <div class="mb-4 p-4 bg-blue-50 border border-blue-200 text-blue-800 rounded-lg flex items-center gap-3">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <div>
                            <span class="font-medium">{{ ucfirst(str_replace('_', ' ', $importType)) }}</span> &mdash;
                            <strong>{{ $totalDataRows }}</strong> data rows found.
                        </div>
                    </div>

                    @if($rows->isEmpty())
                        <div class="mb-4 p-4 bg-yellow-50 border border-yellow-200 text-yellow-800 rounded-lg flex items-center gap-3">
                            <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/>
                            </svg>
                            <span>No data rows found in the file. Make sure your file has content.</span>
                        </div>
                    @else
                        <div class="overflow-x-auto mb-6 border border-gray-200 rounded-lg">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">#</th>
                                        @foreach($headers as $header)
                                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                                {{ $header }}
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    @foreach($rows as $rowIndex => $row)
                                        <tr class="hover:bg-gray-50 {{ $rowIndex >= 5 ? 'hidden' : '' }}">
                                            <td class="px-4 py-2 whitespace-nowrap text-sm text-gray-500">
                                                {{ $rowIndex + 1 }}
                                            </td>
                                            @foreach($headers as $header)
                                                <td class="px-4 py-2 whitespace-nowrap text-sm {{ isset($row[$header]) ? 'text-gray-900' : 'text-gray-400' }}">
                                                    {{ $row[$header] ?? '-' }}
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if($totalDataRows > 5)
                                <div class="px-4 py-3 bg-gray-50 border-t border-gray-200 text-sm text-gray-500 text-center">
                                    Showing 5 of {{ $totalDataRows }} rows.
                                </div>
                            @endif
                        </div>

                        <form action="{{ route('import.store') }}" method="POST"
                              @if($importType === 'stock_opname') x-data="{ stockOpnameId: '' }" @endif
                              class="space-y-4">
                            @csrf
                            <input type="hidden" name="import_type" value="{{ $importType }}">
                            <input type="hidden" name="file_path" value="{{ $filePath }}">

                            @if($importType === 'stock_opname')
                                <div class="p-4 bg-gray-50 rounded-lg border border-gray-200 space-y-4">
                                    <div>
                                        <label for="stock_opname_id" class="block text-sm font-medium text-gray-700 mb-1">Target Batch Stock Opname</label>
                                        <select id="stock_opname_id" name="stock_opname_id" x-model="stockOpnameId"
                                                class="block w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                            <option value="">-- Buat Batch Stock Opname Baru (Isi Reference No. Manual) --</option>
                                            @foreach(($draftBatches ?? collect()) as $draft)
                                                <option value="{{ $draft->id }}">
                                                    {{ $draft->reference_number }} ({{ $draft->period }} &middot; {{ $draft->opname_date?->format('d/m/Y') }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div x-show="!stockOpnameId" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                        <div>
                                            <label for="import_reference_number" class="block text-sm font-medium text-gray-700 mb-1">Reference No. *</label>
                                            <input id="import_reference_number" type="text" name="reference_number"
                                                   :required="!stockOpnameId"
                                                   placeholder="Contoh: SO-2026-001"
                                                   class="block w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                        </div>
                                        <div>
                                            <label for="import_opname_date" class="block text-sm font-medium text-gray-700 mb-1">Tanggal Opname *</label>
                                            <input id="import_opname_date" type="date" name="opname_date"
                                                   value="{{ now()->toDateString() }}"
                                                   :required="!stockOpnameId"
                                                   class="block w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                        </div>
                                        <div>
                                            <label for="import_period" class="block text-sm font-medium text-gray-700 mb-1">Periode SY *</label>
                                            <input id="import_period" type="text" name="period"
                                                   value="{{ $defaultPeriod ?? '' }}"
                                                   :required="!stockOpnameId"
                                                   placeholder="Contoh: 2025/2026 Ganjil"
                                                   class="block w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                                        </div>
                                    </div>
                                </div>
                            @endif

                            <div class="flex items-center gap-4 pt-4 border-t border-gray-200">
                                <a href="{{ $backUrl }}"
                                   class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 transition ease-in-out duration-150">
                                    {{ __('Cancel') }}
                                </a>

                                <x-primary-button class="bg-primary-700 hover:bg-primary-800">
                                    {{ __('Confirm Import') }}
                                </x-primary-button>
                            </div>
                        </form>
                    @endif

                </div>
            </div>
        </div>
    </div>
</x-app-layout>
