<x-app-layout>
    <x-page-header title="Matriks Checklist Seragam Mahasiswa" subtitle="Status pengambilan per item seragam (✓ Sudah Ambil, — Belum Ambil, N/A Bukan Hak) dan status kelengkapan mahasiswa.">
        <x-slot name="actions">
            <a href="{{ route('report.student-checklist', ['period' => $period, 'study_program_id' => $studyProgramId, 'generation_id' => $generationId, 'export' => 1]) }}"
               class="inline-flex items-center px-4 py-2 bg-primary-700 text-white hover:bg-primary-800 rounded-lg text-sm font-medium transition">
                Download Excel Matriks
            </a>
        </x-slot>
    </x-page-header>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-6">
        <form method="GET" action="{{ route('report.student-checklist') }}" class="flex flex-wrap gap-3 items-end">
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Periode SY</label>
                <select name="period" class="border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">{{ blank($periods) ? '-' : 'Semua Periode SY' }}</option>
                    @foreach($periods as $p)
                        <option value="{{ $p }}" @selected($period === $p)>{{ $p }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Program Studi</label>
                <select name="study_program_id" class="border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">Semua Prodi</option>
                    @foreach($studyPrograms as $sp)
                        <option value="{{ $sp->id }}" @selected($studyProgramId === $sp->id)>{{ $sp->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Angkatan</label>
                <select name="generation_id" class="border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">Semua Angkatan</option>
                    @foreach($generations as $gen)
                        <option value="{{ $gen->id }}" @selected($generationId === $gen->id)>{{ $gen->label }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium">
                Tampilkan
            </button>
        </form>
    </div>

    @if($matrix['rows']->isEmpty())
        <x-empty-state title="Belum ada data checklist" description="Tidak ada mahasiswa eligible atau transaksi pada filter yang dipilih." />
    @else
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">NIM</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Prodi</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Periode SY</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tingkat</th>
                        @foreach($matrix['columns'] as $colLabel)
                            <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">{{ $colLabel }}</th>
                        @endforeach
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status Akhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($matrix['rows'] as $row)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono text-xs text-gray-700">{{ $row['nim'] }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $row['name'] }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $row['study_program'] }}</td>
                            <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $row['period'] ?? '-' }}</td>
                            <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $row['student_level_label'] }}</td>
                            @foreach(array_keys($matrix['columns']) as $colKey)
                                @php $mark = $row['marks'][$colKey] ?? 'N/A'; @endphp
                                <td class="px-4 py-3 text-center {{ $mark === '✓' ? 'font-bold text-green-600' : ($mark === '—' ? 'font-bold text-red-400' : ($mark === 'N/A' ? 'text-xs text-gray-400' : 'font-bold text-amber-600')) }}">
                                    {{ $mark }}
                                </td>
                            @endforeach
                            <td class="px-4 py-3 whitespace-nowrap">
                                <x-badge :type="$row['status_type']">{{ $row['status_label'] }}</x-badge>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if(method_exists($matrix['rows'], 'links') && $matrix['rows']->hasPages())
                <div class="px-5 py-3 border-t border-gray-100">
                    {{ $matrix['rows']->links() }}
                </div>
            @endif
        </div>
    @endif
</x-app-layout>
