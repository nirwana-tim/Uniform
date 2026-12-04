<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Item Size Details') }}</h2>
    </x-slot>

    <div>
        <div>
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <div class="space-y-4">
                        <div>
                            <h3 class="text-sm font-medium text-gray-500">Size</h3>
                            <p class="mt-1 text-sm text-gray-900 font-semibold">{{ $itemSize->label }} ({{ $itemSize->code }})</p>
                        </div>

                        <div class="mt-2">
                            <h3 class="text-sm font-medium text-gray-500">Kategori</h3>
                            <div class="flex gap-2">
                                <span class="px-2 py-1 rounded text-xs font-medium bg-primary-100 text-primary-700 {{ $itemSize->is_baju ? 'bg-primary-700 text-primary-700' : 'bg-gray-200 text-gray-500' }}">
                                    {{ $itemSize->is_baju ? 'Baju' : '-' }}
                                </span>
                                <span class="px-2 py-1 rounded text-xs font-medium bg-gray-200 text-gray-500 {{ $itemSize->is_sepatu ? 'bg-primary-100 text-primary-700' : 'bg-gray-200 text-gray-500' }}">
                                    {{ $itemSize->is_sepatu ? 'Sepatu' : '-' }}
                                </span>
                            </div>
                        </div>

                        <div>
                            <h3 class="text-sm font-medium text-gray-500">Category</h3>
                            <p class="mt-1 text-sm text-gray-900">{{ $itemSize->categories->map(fn($c) => $c->label . ' (' . $c->code . ')')->implode(', ') ?: '-' }}</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 mt-6 pt-4 border-t border-gray-200">
                        <a href="{{ route('master-data.item-size.edit', $itemSize) }}" class="inline-flex items-center px-4 py-2 bg-amber-500 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-amber-600 focus:bg-amber-600 active:bg-amber-700 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2 transition ease-in-out duration-150">
                            {{ __('Edit') }}
                        </a>
                        <a href="{{ route('master-data.item-size.index') }}" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 disabled:opacity-25 transition ease-in-out duration-150">
                            {{ __('Back') }}
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
