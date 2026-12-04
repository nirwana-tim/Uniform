<x-app-layout>
    <div>
        <div class="space-y-6">
            <x-page-header title="Riwayat Penjualan Eceran (POS)" subtitle="Rekap transaksi kasir toko, HPP FIFO, dan laba kotor penjualan eceran.">
                <x-slot name="actions">
                    <a href="{{ route('retail.pos.index') }}" class="inline-flex items-center px-4 py-2 bg-primary-700 text-white hover:bg-primary-800 rounded-lg text-sm font-medium transition">
                        + Buka Kasir POS
                    </a>
                </x-slot>
            </x-page-header>

            <div class="grid grid-cols-1 {{ $canViewFinance ? 'md:grid-cols-3' : 'md:grid-cols-1' }} gap-4">
                <x-stat-card title="Total Omset Eceran" :value="'Rp '.number_format($totalRevenue, 0, ',', '.')" color="primary" />
                @if($canViewFinance)
                    <x-stat-card title="Total HPP (FIFO)" :value="'Rp '.number_format($totalHpp ?? 0, 0, ',', '.')" color="warning" />
                    <x-stat-card title="Laba Kotor Eceran" :value="'Rp '.number_format($totalGrossProfit ?? 0, 0, ',', '.')" color="success" />
                @endif
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <form method="GET" action="{{ route('retail.pos.history') }}" class="flex flex-wrap items-center gap-3 mb-4">
                    <input type="text" name="q" value="{{ $search }}" placeholder="Cari nomor struk / pembeli..." class="w-72 border-gray-300 rounded-md text-sm">
                    <select name="payment_method" class="border-gray-300 rounded-md text-sm">
                        <option value="">Semua Metode Bayar</option>
                        <option value="cash" @selected($paymentMethod === 'cash')>Tunai</option>
                        <option value="qris" @selected($paymentMethod === 'qris')>QRIS</option>
                        <option value="transfer" @selected($paymentMethod === 'transfer')>Transfer Bank</option>
                    </select>
                    <button type="submit" class="px-4 py-2 bg-primary-700 text-white rounded-lg text-sm font-medium">Filter</button>
                </form>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Invoice</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tanggal</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Pembeli / Kasir</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Metode</th>
                                <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Total Jual</th>
                                @if($canViewFinance)
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">HPP FIFO</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Laba Kotor</th>
                                @endif
                                <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 text-sm">
                            @forelse($sales as $sale)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-mono font-semibold text-primary-700">{{ $sale->invoice_number }}</td>
                                    <td class="px-4 py-3 text-gray-600">{{ $sale->sold_at?->format('d/m/Y H:i') }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $sale->customer_name ?? 'Umum' }}</div>
                                        <div class="text-xs text-gray-400">Kasir: {{ $sale->cashier?->name ?? '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3"><x-badge type="info">{{ $sale->payment_method_label }}</x-badge></td>
                                    <td class="px-4 py-3 text-right font-semibold text-gray-900">Rp {{ number_format($sale->total_amount, 0, ',', '.') }}</td>
                                    @if($canViewFinance)
                                        <td class="px-4 py-3 text-right text-gray-600">Rp {{ number_format($sale->total_hpp, 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-right font-semibold text-green-700">Rp {{ number_format($sale->gross_profit, 0, ',', '.') }}</td>
                                    @endif
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('retail.pos.receipt', $sale) }}" class="text-xs font-semibold text-primary-700 hover:underline">Lihat Struk</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canViewFinance ? 8 : 6 }}" class="px-6 py-8">
                                        <x-empty-state title="Belum Ada Transaksi Eceran" description="Mulai transaksi pertama melalui menu Kasir Toko (POS)." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">{{ $sales->links() }}</div>
            </div>
        </div>
    </div>
</x-app-layout>
