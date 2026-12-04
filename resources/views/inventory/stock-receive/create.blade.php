<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('New Stock Receive') }}</h2>
            <a href="{{ route('inventory.stock-receive.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-300 focus:bg-gray-300 active:bg-gray-400 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 transition ease-in-out duration-150">{{ __('← Back') }}</a>
        </div>
    </x-slot>

    <div x-data="{
        items: @js(old('items', [])),
        showModal: false,
        itemOpen: false,
        itemSearch: '',
        itemSearchResults: [],
        itemSearchLoading: false,
        itemSearchError: '',
        searchItemsUrl: '{{ route('inventory.stock-receive.search-items') }}',
        variantUrlBase: '{{ url('inventory/stock-receive/variants-by-base-code') }}',
        variantByItemUrl: '{{ url('inventory/stock-receive/variants-by-item') }}',
        newItem: { item_id: '', item_label: '', item_label_display: '', variant_id: '', variant_label: '', quantity: 1, hpp: '' },
        refNo: @js(old('reference_number', '')),
        receiveDate: @js(old('receive_date', date('Y-m-d'))),
        generateRef() {
            const d = (this.receiveDate || new Date().toISOString().slice(0, 10)).replace(/-/g, '');
            const rand = String(Math.floor(1000 + Math.random() * 9000));
            this.refNo = 'SR-' + d + '-' + rand;
        },
        variantOptions: [],
        debounceTimer: null,
        highlightedIdx: -1,
        editIndex: null,

        addItem() {
            if (!this.newItem.item_label_display || !this.newItem.variant_id) {
                alert('Please select an item and variant first.');
                return;
            }

            if (!this.newItem.quantity || Number(this.newItem.quantity) < 1) {
                alert('Quantity must be at least 1.');
                return;
            }

            const varOpt = this.variantOptions.find(o => o.id == this.newItem.variant_id);

            if (!varOpt) {
                alert('Selected variant not found.');
                return;
            }

            const itemData = {
                item_id: varOpt.item_id,
                item_label: this.newItem.item_label,
                variant_id: this.newItem.variant_id,
                variant_label: varOpt.label,
                quantity: Number(this.newItem.quantity),
                hpp: this.newItem.hpp !== '' && this.newItem.hpp !== null ? this.newItem.hpp : 0
            };

            if (this.editIndex !== null) {
                this.items[this.editIndex] = itemData;
                this.editIndex = null;
            } else {
                this.items.push(itemData);
            }

            this.resetForm();
        },

        editItem(index) {
            const item = this.items[index];
            this.editIndex = index;

            this.newItem = {
                item_id: item.item_id,
                item_label: item.item_label,
                item_label_display: item.item_label,
                variant_id: item.variant_id,
                variant_label: item.variant_label,
                quantity: item.quantity,
                hpp: item.hpp
            };

            axios.get(this.variantByItemUrl + '/' + encodeURIComponent(item.item_id))
                .then(res => {
                    this.variantOptions = Array.isArray(res.data) ? res.data : [];
                    this.showModal = true;
                })
                .catch(() => {
                    alert('Gagal memuat daftar varian. Silakan coba lagi.');
                    this.editIndex = null;
                });
        },

        resetForm() {
            this.newItem = { item_id: '', item_label: '', item_label_display: '', variant_id: '', variant_label: '', quantity: 1, hpp: '' };
            this.itemSearch = '';
            this.itemSearchResults = [];
            this.itemSearchError = '';
            this.variantOptions = [];
            this.editIndex = null;
            this.showModal = false;
        },

        removeItem(index) {
            this.items.splice(index, 1);
        },

        doItemSearch() {
            if (this.debounceTimer) clearTimeout(this.debounceTimer);
            if (!this.itemSearch || this.itemSearch.length < 2) {
                this.itemSearchResults = [];
                this.itemSearchError = '';
                return;
            }
            this.debounceTimer = setTimeout(() => {
                this.itemSearchLoading = true;
                this.itemSearchError = '';
                axios.get(this.searchItemsUrl, { params: { q: this.itemSearch } })
                    .then(res => {
                        this.itemSearchResults = Array.isArray(res.data) ? res.data : [];
                        if (!Array.isArray(res.data)) {
                            this.itemSearchError = 'Terjadi kesalahan pada respons pencarian.';
                        }
                    })
                    .catch(err => {
                        this.itemSearchResults = [];
                        const status = err.response ? err.response.status : '';
                        this.itemSearchError = 'Gagal memuat item' + (status ? ' (status ' + status + ')' : '') + '. Silakan coba lagi.';
                    })
                    .finally(() => { this.itemSearchLoading = false; });
            }, 300);
        },

        selectItem(item) {
            this.newItem.item_label = item.label;
            this.newItem.item_label_display = item.label;
            this.newItem.item_id = '';
            this.itemSearch = '';
            this.itemSearchResults = [];
            this.itemOpen = false;
            this.newItem.variant_id = '';
            this.variantOptions = [];

            axios.get(this.variantUrlBase + '/' + encodeURIComponent(item.id))
                .then(res => { this.variantOptions = Array.isArray(res.data) ? res.data : []; })
                .catch(() => { this.variantOptions = []; });
        }
    }">
        <div>
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    @if ($errors->any())
                        <x-alert type="error" class="mb-4">{{ $errors->first() }}</x-alert>
                    @endif
                    <form action="{{ route('inventory.stock-receive.store') }}" method="POST">
                        @csrf

                        <template x-for="(item, index) in items" :key="index">
                            <div>
                                <input type="hidden" :name="'items['+index+'][item_id]'" :value="item.item_id">
                                <input type="hidden" :name="'items['+index+'][item_label]'" :value="item.item_label">
                                <input type="hidden" :name="'items['+index+'][variant_id]'" :value="item.variant_id">
                                <input type="hidden" :name="'items['+index+'][variant_label]'" :value="item.variant_label">
                                <input type="hidden" :name="'items['+index+'][quantity]'" :value="item.quantity">
                                <input type="hidden" :name="'items['+index+'][hpp]'" :value="item.hpp">
                            </div>
                        </template>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="vendor_id" :value="__('Vendor')" />
                                <select id="vendor_id" name="vendor_id" required
                                        class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">-- Select Vendor --</option>
                                    @foreach($vendors as $v)
                                        <option value="{{ $v->id }}" {{ old('vendor_id') == $v->id ? 'selected' : '' }}>{{ $v->name }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('vendor_id')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="receive_date" :value="__('Receive Date')" />
                                <x-text-input id="receive_date" name="receive_date" type="date" class="mt-1 block w-full" x-model="receiveDate" required />
                                <x-input-error :messages="$errors->get('receive_date')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="reference_number" :value="__('Reference No. (Surat Jalan Vendor)')" />
                                <div class="mt-1 flex gap-2">
                                    <x-text-input id="reference_number" name="reference_number" type="text" class="block w-full" x-model="refNo" placeholder="Masukkan Nomor Surat Jalan Vendor" required />
                                    <button type="button" @click="generateRef()" class="shrink-0 px-3 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-md text-xs font-semibold transition">
                                        Generate
                                    </button>
                                </div>
                                <x-input-error :messages="$errors->get('reference_number')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="notes" :value="__('Notes')" />
                                <textarea id="notes" name="notes" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500" rows="2">{{ old('notes') }}</textarea>
                                <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                            </div>
                        </div>

                        <div class="mt-8 border-t pt-6">
                            <div class="flex items-center justify-between mb-4">
                                <x-input-label :value="__('Received Items List')" class="text-base font-semibold" />
                                <button type="button" @click="showModal = true" class="inline-flex items-center px-4 py-2 bg-primary-700 border border-transparent rounded-lg font-semibold text-xs text-white uppercase tracking-widest hover:bg-primary-800 transition shadow-sm">+ Add Item</button>
                            </div>

                            <div class="overflow-x-auto bg-gray-50 rounded-xl border border-gray-200">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-100/70">
                                        <tr>
                                            <th class="px-6 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Item</th>
                                            <th class="px-6 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Variant</th>
                                            <th class="px-6 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider w-24">Qty</th>
                                            <th class="px-6 py-3.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider w-44">HPP Satuan (Rp)</th>
                                            <th class="px-6 py-3.5 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider w-24">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <template x-for="(item, index) in items" :key="index">
                                            <tr class="hover:bg-gray-50/50">
                                                <td class="px-6 py-4 text-sm font-medium text-gray-900" x-text="item.item_label"></td>
                                                <td class="px-6 py-4 text-sm text-gray-500" x-text="item.variant_label"></td>
                                                <td class="px-6 py-4 text-sm text-gray-900 font-semibold" x-text="item.quantity"></td>
                                                <td class="px-6 py-4 text-sm text-gray-700" x-text="'Rp ' + Number(item.hpp || 0).toLocaleString('id-ID')"></td>
                                                <td class="px-6 py-4 text-sm text-center space-x-2">
                                                    <button type="button" @click="editItem(index)" class="text-primary-600 hover:text-primary-800 font-semibold transition">Edit</button>
                                                    <button type="button" @click="removeItem(index)" class="text-red-600 hover:text-red-800 font-semibold transition">Delete</button>
                                                </td>
                                            </tr>
                                        </template>
                                        <tr x-show="items.length === 0">
                                            <td colspan="5" class="px-6 py-10 text-sm text-gray-400 italic text-center">
                                                No items added yet. Please click "+ Add Item".
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <x-input-error :messages="$errors->get('items')" class="mt-2" />
                        </div>

                        <div class="mt-8 flex items-center gap-3 border-t pt-6">
                            <x-primary-button>{{ __('Save Receive') }}</x-primary-button>
                            <a href="{{ route('inventory.stock-receive.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-lg font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-300 transition">{{ __('Cancel') }}</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div x-show="showModal" class="fixed inset-0 z-50 overflow-y-auto" x-cloak>
            <div x-show="showModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 bg-gray-500/75 backdrop-blur-sm transition-opacity" @click="resetForm()"></div>

            <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                <div x-show="showModal"
                     x-transition:enter="ease-out duration-300"
                     x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                     x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                     x-transition:leave="ease-in duration-200"
                     x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                     x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                     class="relative transform overflow-hidden rounded-xl bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg p-6">
                    
                    <div class="flex items-center justify-between border-b pb-3 mb-4">
                        <h3 class="text-base font-bold text-gray-900" x-text="editIndex !== null ? 'Edit Item' : 'Add Item'">Add Item</h3>
                        <button type="button" @click="resetForm()" class="text-gray-400 hover:text-gray-500 transition">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="space-y-4">
                        <div class="relative" @click.outside="itemOpen = false">
                            <x-input-label :value="__('Select Item Variant')" class="mb-1" />
                            <div @click="itemOpen = !itemOpen; if(itemOpen) $nextTick(() => $refs.itemInput.focus())"
                                 class="mt-1 w-full border border-gray-300 rounded-md shadow-sm text-sm cursor-pointer bg-white flex items-center justify-between px-3 py-2"
                                 :class="itemOpen ? 'ring-2 ring-primary-500 border-primary-500' : ''">
                                <span x-text="newItem.item_label_display || '-- Select Item --'"
                                      :class="newItem.item_label_display ? 'text-gray-900' : 'text-gray-400'"></span>
                                <svg class="w-4 h-4 text-gray-400 transition-transform" :class="itemOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </div>

                            <div x-show="itemOpen" x-cloak
                                 class="absolute z-20 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-60 overflow-hidden">
                                <div class="sticky top-0 bg-white p-2 border-b border-gray-100">
                                    <input x-ref="itemInput" x-model="itemSearch" @input="doItemSearch()" @keydown.escape="itemOpen = false"
                                           type="text" placeholder="Type item name or code..."
                                           class="w-full px-3 py-1.5 text-sm border border-gray-200 rounded-md focus:border-primary-500 focus:ring-1 focus:ring-primary-500 outline-none" />
                                </div>
                                <ul class="overflow-y-auto max-h-48 py-1">
                                    <li x-show="itemSearchLoading" class="px-3 py-2 text-sm text-gray-400 italic">Searching...</li>
                                    <li x-show="itemSearchError" class="px-3 py-2 text-sm text-red-600 text-center" x-text="itemSearchError"></li>
                                    <template x-for="(item, index) in itemSearchResults" :key="item.id">
                                        <li @click="selectItem(item)" @mouseenter="highlightedIdx = index"
                                            class="px-3 py-2 text-sm cursor-pointer hover:bg-primary-50 hover:text-primary-700 text-gray-900">
                                            <span x-text="item.label"></span>
                                        </li>
                                    </template>
                                    <li x-show="!itemSearchLoading && !itemSearchError && itemSearch.length >= 2 && itemSearchResults.length === 0"
                                        class="px-3 py-2 text-sm text-gray-400 italic text-center">Not found</li>
                                </ul>
                            </div>
                        </div>

                        <div>
                            <x-input-label :value="__('Select Size Variant')" class="mb-1" />
                            <select x-model="newItem.variant_id" required class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <option value="">-- Select Size Variant --</option>
                                <template x-for="opt in variantOptions" :key="opt.id">
                                    <option :value="opt.id" x-text="opt.label"></option>
                                </template>
                            </select>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <x-input-label :value="__('Quantity')" class="mb-1" />
                                <x-text-input type="number" x-model="newItem.quantity" min="1" class="w-full text-sm" required />
                            </div>
                            <div>
                                <x-input-label :value="__('HPP Satuan / Harga Beli Modal (Rp)')" class="mb-1" />
                                <x-text-input type="number" x-model="newItem.hpp" min="0" placeholder="0" class="w-full text-sm" required />
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end gap-2 border-t pt-4">
                        <button type="button" @click="resetForm()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-semibold rounded-lg transition">Cancel</button>
                        <button type="button" @click="addItem()" class="px-4 py-2 bg-primary-700 hover:bg-primary-800 text-white text-xs font-semibold rounded-lg transition shadow-sm" x-text="editIndex !== null ? 'Update Item' : 'Add to List'"></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
