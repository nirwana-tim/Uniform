<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Create New Stock Opname Batch') }}</h2>
            <a href="{{ route('inventory.stock-opname.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-300 focus:bg-gray-300 active:bg-gray-400 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 transition ease-in-out duration-150">{{ __('← Back') }}</a>
        </div>
    </x-slot>

    <div x-data="{
        refNo: @js(old('reference_number', '')),
        period: @js(old('period', '')),
        generateRef() {
            const p = (this.period || new Date().toISOString().slice(0, 7)).replace(/[^a-zA-Z0-9\/-]/g, '');
            const rand = String(Math.floor(1000 + Math.random() * 9000));
            this.refNo = 'SO-' + p + '-' + rand;
        }
    }">
        <div>
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <form action="{{ route('inventory.stock-opname.store') }}" method="POST">
                        @csrf

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="reference_number" :value="__('Reference No.')" />
                                <div class="mt-1 flex gap-2">
                                    <x-text-input id="reference_number" name="reference_number" type="text" class="block w-full" x-model="refNo" placeholder="Masukkan Nomor Referensi Opname" required />
                                    <button type="button" @click="generateRef()" class="shrink-0 px-3 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-md text-xs font-semibold transition">
                                        Generate
                                    </button>
                                </div>
                                <x-input-error :messages="$errors->get('reference_number')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="opname_date" :value="__('Opname Date')" />
                                <x-text-input id="opname_date" name="opname_date" type="date" class="mt-1 block w-full" :value="old('opname_date', date('Y-m-d'))" required />
                                <x-input-error :messages="$errors->get('opname_date')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="period" :value="__('Period / Tahun Akademik')" />
                                <x-text-input id="period" name="period" type="text" class="mt-1 block w-full" x-model="period" required placeholder="Contoh: 2026/2027" />
                                <x-input-error :messages="$errors->get('period')" class="mt-2" />
                            </div>
                            <div class="md:col-span-2">
                                <x-input-label for="notes" :value="__('Notes')" />
                                <textarea id="notes" name="notes" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500" rows="3">{{ old('notes') }}</textarea>
                                <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                            </div>
                        </div>

                        <div class="mt-6 flex items-center gap-3">
                            <x-primary-button>{{ __('Save') }}</x-primary-button>
                            <a href="{{ route('inventory.stock-opname.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-300 focus:bg-gray-300 active:bg-gray-400 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 transition ease-in-out duration-150">{{ __('Cancel') }}</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
