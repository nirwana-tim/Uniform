<x-app-layout>
    <div>
        <div class="space-y-6">
            <x-page-header title="Level Mahasiswa" />

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">No</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Kode</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Deskripsi</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @forelse($studentLevels as $level)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $loop->iteration }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <code class="text-sm font-mono text-gray-800">{{ $level->kode }}</code>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{{ $level->deskripsi }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @switch($level->status)
                                    @case('Freshman')
                                        <x-badge type="info">{{ $level->status }}</x-badge>
                                        @break
                                    @case('Continuing')
                                        <x-badge type="warning">{{ $level->status }}</x-badge>
                                        @break
                                    @case('Graduated')
                                        <x-badge type="neutral">{{ $level->status }}</x-badge>
                                        @break
                                    @default
                                        <x-badge type="primary">{{ $level->status }}</x-badge>
                                @endswitch
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="4" class="px-6 py-8 text-center text-sm text-gray-500">Belum ada data level mahasiswa.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
