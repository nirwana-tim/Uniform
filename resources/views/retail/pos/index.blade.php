<x-app-layout>
    <div x-data="{
        products: @js($initialProducts),
        cart: [],
        query: '',
        loading: false,
        searchError: '',
        customerName: @js(old('customer_name', 'Umum')),
        paymentMethod: @js(old('payment_method', 'cash')),
        paidAmount: @js((int) old('paid_amount', 0)),
        notes: @js(old('notes', '')),
        searchUrl: '{{ route('retail.pos.search-items') }}',
        debounceTimer: null,

        init() {
            this.$watch('paymentMethod', () => {
                if (this.paymentMethod === 'cash') {
                    this.syncPaidAmount();
                }
            });
        },

        searchProducts() {
            if (this.debounceTimer) clearTimeout(this.debounceTimer);
            this.debounceTimer = setTimeout(() => {
                this.loading = true;
                this.searchError = '';
                axios.get(this.searchUrl, { params: { q: this.query } })
                    .then(res => { this.products = Array.isArray(res.data) ? res.data : []; })
                    .catch(() => {
                        this.searchError = 'Gagal mencari barang. Periksa koneksi lalu coba lagi.';
                    })
                    .finally(() => { this.loading = false; });
            }, 250);
        },

        clampQuantity(item) {
            let q = parseInt(item.quantity, 10);
            if (isNaN(q) || q < 1) q = 1;
            if (item.stock > 0 && q > item.stock) q = item.stock;
            item.quantity = q;
            this.syncPaidAmount();
        },

        addToCart(product) {
            if (product.stock <= 0) return;
            const existing = this.cart.find(c => c.variant_id === product.variant_id);
            if (existing) {
                if (existing.quantity < product.stock) {
                    existing.quantity++;
                }
            } else {
                this.cart.push({
                    item_id: product.item_id,
                    variant_id: product.variant_id,
                    item_name: product.item_name,
                    sku: product.sku,
                    size_label: product.size_label,
                    selling_price: Number(product.selling_price || 0),
                    stock: Number(product.stock || 0),
                    quantity: 1
                });
            }
            if (this.paymentMethod === 'cash' && this.paidAmount < this.total) {
                this.paidAmount = this.total;
            }
        },

        removeFromCart(idx) {
            this.cart.splice(idx, 1);
            if (this.paymentMethod === 'cash') {
                this.paidAmount = this.total;
            }
        },

        syncPaidAmount() {
            if (this.paymentMethod === 'cash' && this.paidAmount < this.total) {
                this.paidAmount = this.total;
            }
        },

        get total() {
            return this.cart.reduce((sum, item) => sum + (item.selling_price * item.quantity), 0);
        },

        get change() {
            if (this.paymentMethod !== 'cash') return 0;
            return Math.max(0, Number(this.paidAmount || 0) - this.total);
        },

        fmt(n) {
            return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
        }
    }">
        <div class="space-y-6">
            <x-page-header title="Kasir Toko Eceran (Retail POS)" subtitle="Penjualan langsung tanpa NIM/kuota distribusi. Harga terkunci dari Item Price aktif & stok dipotong FIFO.">
                <x-slot name="actions">
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="bg-white border border-gray-200 rounded-lg px-3 py-1.5 text-xs">
                            <span class="text-gray-500">Hari ini:</span>
                            <span class="font-bold text-primary-700 ml-1">{{ $todaySalesCount }} transaksi</span>
                            <span class="text-gray-400 mx-1">&middot;</span>
                            <span class="font-bold text-gray-900">Rp {{ number_format($todayRevenue, 0, ',', '.') }}</span>
                        </div>
                        <a href="{{ route('retail.pos.history') }}" class="px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-xs font-semibold transition">
                            Riwayat Transaksi
                        </a>
                    </div>
                </x-slot>
            </x-page-header>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                {{-- Katalog & Pencarian Barang --}}
                <div class="lg:col-span-7 bg-white rounded-xl border border-gray-200 shadow-sm p-5 space-y-4">
                    <div>
                        <input type="text"
                               x-model="query"
                               @input="searchProducts()"
                               placeholder="Scan barcode SKU atau ketik nama/kode barang..."
                               class="w-full border-gray-300 rounded-lg shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm"
                               autofocus>
                    </div>

                    <div x-show="loading" class="text-xs text-gray-400 italic">Mencari barang...</div>
                    <div x-show="searchError" x-cloak class="text-xs text-red-600" x-text="searchError"></div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-h-[540px] overflow-y-auto pr-1">
                        <template x-for="product in products" :key="product.variant_id">
                            <button type="button"
                                    @click="addToCart(product)"
                                    :disabled="product.stock <= 0"
                                    class="text-left p-3.5 rounded-xl border transition flex flex-col justify-between"
                                    :class="product.stock > 0 ? 'border-gray-200 hover:border-primary-500 hover:bg-primary-50/40 cursor-pointer' : 'border-gray-100 bg-gray-50 opacity-60 cursor-not-allowed'">
                                <div>
                                    <div class="flex items-start justify-between gap-2">
                                        <p class="text-sm font-semibold text-gray-900 leading-tight" x-text="product.item_name"></p>
                                        <span class="shrink-0 px-2 py-0.5 rounded-full text-[11px] font-semibold"
                                              :class="product.stock > 0 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
                                              x-text="'Stok: ' + product.stock"></span>
                                    </div>
                                    <p class="text-xs font-mono text-gray-500 mt-1" x-text="product.sku + ' · Uk: ' + product.size_label"></p>
                                </div>
                                <p class="text-sm font-bold text-primary-700 mt-2.5" x-text="fmt(product.selling_price)"></p>
                            </button>
                        </template>
                        <div x-show="!loading && products.length === 0" class="sm:col-span-2 text-center py-8 text-sm text-gray-400">
                            Barang tidak ditemukan.
                        </div>
                    </div>
                </div>

                {{-- Keranjang & Pembayaran --}}
                <div class="lg:col-span-5 bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col justify-between">
                    <form method="POST" action="{{ route('retail.pos.checkout') }}" class="space-y-4">
                        @csrf

                        @if ($errors->any())
                            <x-alert type="error">
                                <ul class="list-disc list-inside space-y-0.5">
                                    @foreach ($errors->all() as $err)
                                        <li>{{ $err }}</li>
                                    @endforeach
                                </ul>
                            </x-alert>
                        @endif

                        <h3 class="text-base font-bold text-gray-900 border-b border-gray-100 pb-2">Keranjang Belanja</h3>

                        <div class="space-y-2 max-h-64 overflow-y-auto">
                            <template x-for="(item, idx) in cart" :key="item.variant_id">
                                <div class="flex items-center justify-between gap-2 p-2.5 bg-gray-50 rounded-lg border border-gray-100">
                                    <input type="hidden" :name="'items['+idx+'][item_id]'" :value="item.item_id">
                                    <input type="hidden" :name="'items['+idx+'][variant_id]'" :value="item.variant_id">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-medium text-gray-900 truncate" x-text="item.item_name"></p>
                                        <p class="text-xs text-gray-500" x-text="item.size_label + ' × ' + fmt(item.selling_price)"></p>
                                    </div>
                                    <input type="number"
                                           :name="'items['+idx+'][quantity]'"
                                           x-model.number="item.quantity"
                                           @input="syncPaidAmount()"
                                           @change="clampQuantity(item)"
                                           min="1"
                                           :max="item.stock"
                                           class="w-16 border-gray-300 rounded-md text-xs text-center">
                                    <button type="button" @click="removeFromCart(idx)" class="text-red-500 hover:text-red-700 text-xs font-semibold px-1">&times;</button>
                                </div>
                            </template>
                            <div x-show="cart.length === 0" class="text-center py-8 text-sm text-gray-400 italic">
                                Klik barang di sebelah kiri untuk menambahkan ke keranjang.
                            </div>
                        </div>

                        <div class="border-t border-gray-200 pt-3 space-y-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Nama Pembeli (Opsional)</label>
                                <input type="text" name="customer_name" x-model="customerName" class="w-full border-gray-300 rounded-md text-sm">
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Metode Pembayaran</label>
                                <div class="grid grid-cols-3 gap-2">
                                    <label class="cursor-pointer border rounded-lg p-2 text-center text-xs font-semibold transition"
                                           :class="paymentMethod === 'cash' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-gray-200 text-gray-600'">
                                        <input type="radio" name="payment_method" value="cash" x-model="paymentMethod" class="hidden">
                                        Tunai
                                    </label>
                                    <label class="cursor-pointer border rounded-lg p-2 text-center text-xs font-semibold transition"
                                           :class="paymentMethod === 'qris' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-gray-200 text-gray-600'">
                                        <input type="radio" name="payment_method" value="qris" x-model="paymentMethod" class="hidden">
                                        QRIS
                                    </label>
                                    <label class="cursor-pointer border rounded-lg p-2 text-center text-xs font-semibold transition"
                                           :class="paymentMethod === 'transfer' ? 'border-primary-700 bg-primary-50 text-primary-700' : 'border-gray-200 text-gray-600'">
                                        <input type="radio" name="payment_method" value="transfer" x-model="paymentMethod" class="hidden">
                                        Transfer
                                    </label>
                                </div>
                            </div>

                            <div x-show="paymentMethod === 'cash'" class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">Uang Diterima (Rp)</label>
                                    <input type="number" name="paid_amount" x-model.number="paidAmount" min="0" step="500" class="w-full border-gray-300 rounded-md text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">Kembalian</label>
                                    <div class="px-3 py-2 bg-green-50 border border-green-200 rounded-md text-sm font-bold text-green-700" x-text="fmt(change)"></div>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Catatan (Opsional)</label>
                                <input type="text" name="notes" x-model="notes" placeholder="Catatan transaksi..." class="w-full border-gray-300 rounded-md text-sm">
                            </div>

                            @if ($errors->any())
                                <x-alert type="error">{{ $errors->first() }}</x-alert>
                            @endif

                            <div class="flex items-center justify-between pt-2 border-t border-gray-100">
                                <span class="text-sm font-semibold text-gray-700">Total Bayar</span>
                                <span class="text-xl font-bold text-primary-700" x-text="fmt(total)"></span>
                            </div>

                            <button type="submit"
                                    :disabled="cart.length === 0 || (paymentMethod === 'cash' && paidAmount < total)"
                                    class="w-full py-3 bg-primary-700 hover:bg-primary-800 disabled:opacity-50 disabled:cursor-not-allowed text-white rounded-lg text-sm font-bold uppercase tracking-wider transition shadow-sm">
                                Bayar & Cetak Struk
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
