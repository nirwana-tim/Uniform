<x-app-layout>
    <x-page-header title="Rekap Pembagian & Audit Historis Mahasiswa" subtitle="Ringkasan per Prodi serta rincian individu mahasiswa (NIM, Nama, Prodi, Tingkat saat ambil, SY, barang & tanggal ambil).">
        <x-slot name="actions">
            <a href="{{ route('report.distribution-recap', ['period' => $period, 'study_program_id' => $studyProgramId, 'generation_id' => $generationId ?? null, 'export' => 1]) }}"
               class="inline-flex items-center px-4 py-2 bg-primary-700 text-white hover:bg-primary-800 rounded-lg text-sm font-medium transition">
                Download Excel Rincian & Audit
            </a>
        </x-slot>
    </x-page-header>

    <div class="mb-5">
        <form method="GET" action="{{ route('report.distribution-recap') }}" class="flex flex-wrap gap-3 items-end">
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Periode SY</label>
                <select name="period" class="border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">{{ blank($periods) ? '-' : 'Semua Periode SY' }}</option>
                    @foreach($periods as $p)
                        <option value="{{ $p }}" @selected($period === $p)>{{ $p }}</option>
                    @endforeach
                </select>
            </div>
            @if(isset($studyPrograms))
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Program Studi</label>
                <select name="study_program_id" class="border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">Semua Prodi</option>
                    @foreach($studyPrograms as $prodi)
                        <option value="{{ $prodi->id }}" @selected(($studyProgramId ?? '') == $prodi->id)>{{ $prodi->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            @if(isset($generations))
            <div>
                <label class="block text-xs font-medium text-gray-700 mb-1">Angkatan</label>
                <select name="generation_id" class="border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">Semua Angkatan</option>
                    @foreach($generations as $gen)
                        <option value="{{ $gen->id }}" @selected(($generationId ?? '') == $gen->id)>{{ $gen->label }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <button type="submit" class="bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium">
                Tampilkan
            </button>
        </form>
    </div>

    <div x-data="{ tab: @js(request('tab') === 'student' || request()->has('student_page') || request()->has('page') ? 'student' : 'prodi') }" class="space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <x-stat-card title="Total Eligible" value="{{ number_format($data->sum('total_eligible')) }}" color="primary" />
            <x-stat-card title="Sudah Menerima" value="{{ number_format($data->sum('total_received')) }}" color="success" />
            <x-stat-card title="Belum Menerima" value="{{ number_format($data->sum('not_received')) }}" color="danger" />
        </div>

        <div class="border-b border-gray-200 flex gap-4">
            <button type="button" @click="tab = 'prodi'"
                    class="pb-2.5 text-sm font-semibold border-b-2 transition"
                    :class="tab === 'prodi' ? 'border-primary-700 text-primary-700' : 'border-transparent text-gray-500 hover:text-gray-700'">
                Ringkasan per Prodi ({{ $data->count() }})
            </button>
            <button type="button" @click="tab = 'student'"
                    class="pb-2.5 text-sm font-semibold border-b-2 transition"
                    :class="tab === 'student' ? 'border-primary-700 text-primary-700' : 'border-transparent text-gray-500 hover:text-gray-700'">
                Rincian per Mahasiswa & Audit ({{ isset($studentDetails) ? (method_exists($studentDetails, 'total') ? $studentDetails->total() : $studentDetails->count()) : 0 }})
            </button>
        </div>

        {{-- Tab 1: Ringkasan per Prodi --}}
        <div x-show="tab === 'prodi'">
            @if($data->isEmpty())
                <x-empty-state title="Belum ada data" description="Belum ada data distribusi yang tersedia untuk filter ini." />
            @else
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">No</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Program Studi</th>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Eligible</th>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Sudah Menerima</th>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Belum Menerima</th>
                                <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Progress</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($data as $index => $row)
                                @php
                                    $progress = $row->total_eligible > 0 ? round(($row->total_received / $row->total_eligible) * 100) : 0;
                                @endphp
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="px-4 py-3 text-sm text-gray-500">{{ $index + 1 }}</td>
                                    <td class="px-4 py-3 text-sm font-medium text-gray-800">{{ $row->study_program_name }}</td>
                                    <td class="px-4 py-3 text-sm text-center font-semibold text-gray-700">{{ number_format($row->total_eligible) }}</td>
                                    <td class="px-4 py-3 text-sm text-center">
                                        @if($row->total_received > 0)
                                            <x-badge type="success">{{ number_format($row->total_received) }}</x-badge>
                                        @else
                                            <span class="text-gray-400">0</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-sm text-center">
                                        @if($row->not_received > 0)
                                            <x-badge type="danger">{{ number_format($row->not_received) }}</x-badge>
                                        @else
                                            <x-badge type="success">0</x-badge>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <div class="w-24 bg-gray-200 rounded-full h-2">
                                                <div class="bg-primary-700 h-2 rounded-full" style="width: {{ min(100, $progress) }}%"></div>
                                            </div>
                                            <span class="text-xs text-gray-500 font-medium">{{ $progress }}%</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Tab 2: Rincian Individu & Audit Historis (Poin 15, 18, 20) --}}
        <div x-show="tab === 'student'" x-cloak>
            @if(!isset($studentDetails) || $studentDetails->isEmpty())
                <x-empty-state title="Belum ada rincian mahasiswa" description="Belum ada data transaksi atau mahasiswa eligible untuk filter ini." />
            @else
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">NIM</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nama Mahasiswa</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Prodi</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Periode SY</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tingkat Saat Ambil</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Tanggal Ambil</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Barang & Ukuran</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($studentDetails as $detail)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-mono text-xs text-gray-700">{{ $detail['nim'] }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $detail['name'] }}</div>
                                        @if($detail['student_status'] !== 'Aktif')
                                            <x-badge type="neutral">{{ $detail['student_status'] }}</x-badge>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-600">{{ $detail['study_program_name'] }}</td>
                                    <td class="px-4 py-3">
                                        <x-badge type="primary">{{ $detail['period'] }}</x-badge>
                                        @if($detail['is_backlog_claim'])
                                            <div class="text-[11px] text-amber-700 mt-0.5">Hak asal: {{ $detail['entitlement_period'] }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-700">{{ $detail['student_level_label'] }}</td>
                                    <td class="px-4 py-3 text-xs text-gray-600 whitespace-nowrap">{{ $detail['pickup_time'] }}</td>
                                    <td class="px-4 py-3 text-xs text-gray-700">{{ $detail['items_summary'] }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <x-badge :type="$detail['status_type']">{{ $detail['status_label'] }}</x-badge>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if(method_exists($studentDetails, 'links') && $studentDetails->hasPages())
                        <div class="px-5 py-3 border-t border-gray-100">
                            {{ $studentDetails->appends(['tab' => 'student'])->links() }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
