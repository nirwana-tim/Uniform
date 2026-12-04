<x-app-layout>
    <div class="py-10">
        <div class="max-w-md mx-auto px-4">
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 print:border-0 print:shadow-none">
                <div class="text-center border-b border-dashed border-gray-300 pb-4 mb-4">
                    <h2 class="text-lg font-bold text-primary-700">HORIZON UNISTOCK</h2>
                    <p class="text-xs text-gray-500">Struk Penjualan Toko Eceran</p>
                    <p class="text-xs font-mono text-gray-700 mt-2">{{ $sale->invoice_number }}</p>
                    <p class="text-xs text-gray-500">{{ $sale->sold_at?->format('d/m/Y H:i') }} &middot; Kasir: {{ $sale->cashier?->name ?? '-' }}</p>
                    <p class="text-xs text-gray-500">Pembeli: {{ $sale->customer_name ?? 'Umum' }}</p>
                </div>

                <div class="space-y-2 border-b border-dashed border-gray-300 pb-4 mb-4 text-sm">
                    @foreach($sale->items as $item)
                        <div class="flex justify-between gap-2">
                            <div>
                                <div class="font-medium text-gray-900">{{ $item->item_name_snapshot }}</div>
                                <div class="text-xs text-gray-500">{{ $item->size_snapshot }} &middot; {{ $item->quantity }} &times; Rp {{ number_format($item->selling_price, 0, ',', '.') }}</div>
                            </div>
                            <div class="font-semibold text-gray-900 whitespace-nowrap">Rp {{ number_format($item->line_total, 0, ',', '.') }}</div>
                        </div>
                    @endforeach
                </div>

                <div class="space-y-1.5 text-sm">
                    <div class="flex justify-between font-bold text-gray-900 text-base">
                        <span>Total</span>
                        <span>Rp {{ number_format($sale->total_amount, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-xs text-gray-600">
                        <span>Metode Bayar</span>
                        <span>{{ $sale->payment_method_label }}</span>
                    </div>
                    <div class="flex justify-between text-xs text-gray-600">
                        <span>Dibayar</span>
                        <span>Rp {{ number_format($sale->paid_amount, 0, ',', '.') }}</span>
                    </div>
                    @if($sale->payment_method === 'cash')
                        <div class="flex justify-between text-xs font-semibold text-green-700">
                            <span>Kembalian</span>
                            <span>Rp {{ number_format($sale->change_amount, 0, ',', '.') }}</span>
                        </div>
                    @endif
                </div>

                <p class="text-center text-xs text-gray-400 mt-6 pt-3 border-t border-gray-100">Terima kasih atas pembelian Anda.</p>

                <div class="mt-6 flex items-center justify-center gap-3 print:hidden">
                    <button type="button" onclick="window.print()" class="px-4 py-2 bg-primary-700 text-white hover:bg-primary-800 rounded-lg text-xs font-semibold transition">
                        Cetak Struk
                    </button>
                    <a href="{{ route('retail.pos.index') }}" class="px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-xs font-semibold transition">
                        Transaksi Baru
                    </a>
                    <a href="{{ route('retail.pos.history') }}" class="px-4 py-2 border border-gray-300 text-gray-700 hover:bg-gray-50 rounded-lg text-xs font-semibold transition">
                        Riwayat
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
