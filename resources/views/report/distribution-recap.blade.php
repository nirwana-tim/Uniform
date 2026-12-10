<x-app-layout>
    <x-page-header title="Rekap Pembagian &amp; Monitoring Entitlement" subtitle="Ringkasan per Prodi serta monitoring detail per mahasiswa: hak entitlement dibandingkan barang yang sudah diterima dan belum diterima.">
        <x-slot name="actions">
            <a href="{{ route('report.distribution-recap', [
                'period' => $period,
                'study_program_id' => $studyProgramId,
                'generation_id' => $generationId ?? null,
                'q' => $search ?? null,
                'pickup_status' => $pickupStatus ?? null,
                'export' => 1,
            ]) }}"
               class="inline-flex items-center px-4 py-2 bg-primary-700 text-white hover:bg-primary-800 rounded-lg text-sm font-medium transition">
                Download Excel Rincian &amp; Audit
            </a>
        </x-slot>
    </x-page-header>

    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-6">
        <form method="GET" action="{{ route('report.distribution-recap') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <div class="lg:col-span-3">
                <label for="recap_q" class="block text-xs font-medium text-gray-700 mb-1">Cari NIM / Nama Mahasiswa</label>
                <input id="recap_q" type="text" name="q" value="{{ $search ?? '' }}" placeholder="Ketik NIM atau nama..."
                       class="w-full border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
            </div>
            <div class="lg:col-span-2">
                <label for="recap_period" class="block text-xs font-medium text-gray-700 mb-1">Periode SY</label>
                <select id="recap_period" name="period" class="w-full border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">{{ blank($periods) ? '-' : 'Semua Periode SY' }}</option>
                    @foreach($periods as $p)
                        <option value="{{ $p }}" @selected($period === $p)>{{ $p }}</option>
                    @endforeach
                </select>
            </div>
            @if(isset($studyPrograms))
            <div class="lg:col-span-2">
                <label for="recap_prodi" class="block text-xs font-medium text-gray-700 mb-1">Program Studi</label>
                <select id="recap_prodi" name="study_program_id" class="w-full border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">Semua Prodi</option>
                    @foreach($studyPrograms as $prodi)
                        <option value="{{ $prodi->id }}" @selected(($studyProgramId ?? '') == $prodi->id)>{{ $prodi->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            @if(isset($generations))
            <div class="lg:col-span-2">
                <label for="recap_gen" class="block text-xs font-medium text-gray-700 mb-1">Angkatan</label>
                <select id="recap_gen" name="generation_id" class="w-full border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">Semua Angkatan</option>
                    @foreach($generations as $gen)
                        <option value="{{ $gen->id }}" @selected(($generationId ?? '') == $gen->id)>{{ $gen->label }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div class="lg:col-span-2">
                <label for="recap_status" class="block text-xs font-medium text-gray-700 mb-1">Status Pengambilan</label>
                <select id="recap_status" name="pickup_status" class="w-full border-gray-300 rounded-lg text-sm focus:ring-primary-500 focus:border-primary-500">
                    <option value="">Semua Status</option>
                    <option value="completed" @selected(($pickupStatus ?? '') === 'completed')>Sudah Ambil (Lengkap)</option>
                    <option value="partial" @selected(($pickupStatus ?? '') === 'partial')>Sebagian (Ada Sisa)</option>
                    <option value="unclaimed" @selected(($pickupStatus ?? '') === 'unclaimed')>Belum Ambil</option>
                    <option value="incomplete" @selected(($pickupStatus ?? '') === 'incomplete')>Belum Lengkap (Sebagian + Belum)</option>
                </select>
            </div>
            <div class="lg:col-span-1 flex items-center gap-2">
                <button type="submit" class="w-full bg-primary-700 text-white hover:bg-primary-800 rounded-lg px-4 py-2 text-sm font-medium transition">
                    Tampilkan
                </button>
            </div>
        </form>
    </div>

    @php
        $showStudentTabDefault = request('tab') === 'student'
            || request()->has('student_page')
            || request()->has('page')
            || filled($search ?? null)
            || filled($pickupStatus ?? null);
    @endphp

    <div x-data="{ tab: @js($showStudentTabDefault ? 'student' : 'prodi') }" class="space-y-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <x-stat-card title="Total Eligible (Prodi)" value="{{ number_format($data->sum('total_eligible')) }}" color="primary" />
            <x-stat-card title="Lengkap / Sudah Ambil" value="{{ number_format($studentMonitoringSummary['completed'] ?? $data->sum('total_received')) }}" color="success" />
            <x-stat-card title="Sebagian (Belum Lengkap)" value="{{ number_format($studentMonitoringSummary['partial'] ?? 0) }}" color="warning" />
            <x-stat-card title="Belum Ambil Sama Sekali" value="{{ number_format($studentMonitoringSummary['unclaimed'] ?? $data->sum('not_received')) }}" color="danger" />
        </div>

        <div class="border-b border-gray-200 flex gap-6">
            <button type="button" @click="tab = 'prodi'"
                    class="pb-2.5 text-sm font-semibold border-b-2 transition"
                    :class="tab === 'prodi' ? 'border-primary-700 text-primary-700' : 'border-transparent text-gray-500 hover:text-gray-700'">
                Ringkasan per Prodi ({{ $data->count() }})
            </button>
            <button type="button" @click="tab = 'student'"
                    class="pb-2.5 text-sm font-semibold border-b-2 transition"
                    :class="tab === 'student' ? 'border-primary-700 text-primary-700' : 'border-transparent text-gray-500 hover:text-gray-700'">
                Monitoring Per Mahasiswa ({{ isset($studentDetails) ? (method_exists($studentDetails, 'total') ? $studentDetails->total() : $studentDetails->count()) : 0 }})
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

        {{-- Tab 2: Monitoring Detail Per Mahasiswa vs Entitlement --}}
        <div x-show="tab === 'student'" x-cloak>
            @if(!isset($studentDetails) || $studentDetails->isEmpty())
                <x-empty-state title="Belum ada rincian mahasiswa" description="Belum ada data transaksi atau mahasiswa eligible untuk filter ini." />
            @else
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Mahasiswa</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Periode &amp; Tingkat</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Hak Barang (Entitlement)</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Sudah Diterima</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Belum Diterima</th>
                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status &amp; Progress</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($studentDetails as $detail)
                                <tr class="hover:bg-gray-50 align-top transition-colors">
                                    <td class="px-4 py-3 min-w-[200px]">
                                        <div class="font-semibold text-gray-900">
                                            @if(!empty($detail['student_can_view']))
                                                <a href="{{ route('students.show', $detail['nim']) }}" class="hover:text-primary-700 hover:underline">
                                                    {{ $detail['name'] }}
                                                </a>
                                            @else
                                                {{ $detail['name'] }}
                                            @endif
                                        </div>
                                        <div class="text-xs font-mono text-gray-500 mt-0.5">{{ $detail['nim'] }}</div>
                                        <div class="text-xs text-gray-500 mt-0.5">{{ $detail['study_program_name'] }}</div>
                                        @if($detail['student_status'] !== 'Aktif')
                                            <div class="mt-1">
                                                <x-badge type="neutral">{{ $detail['student_status'] }}</x-badge>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <x-badge type="primary">{{ $detail['period'] }}</x-badge>
                                        <div class="text-xs font-medium text-gray-700 mt-1">{{ $detail['student_level_label'] }}</div>
                                        @if($detail['is_backlog_claim'])
                                            <div class="text-[11px] text-amber-700 mt-0.5">Klaim Backlog ({{ $detail['entitlement_period'] }})</div>
                                        @endif
                                        @if($detail['pickup_time'] && $detail['pickup_time'] !== '-')
                                            <div class="text-[11px] text-gray-400 mt-0.5">Ambil: {{ $detail['pickup_time'] }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 min-w-[200px]">
                                        @if(!empty($detail['entitled_items']))
                                            <ul class="space-y-1 text-xs text-gray-700">
                                                @foreach($detail['entitled_items'] as $ent)
                                                    <li class="flex items-center justify-between gap-2">
                                                        <span>&bull; {{ $ent['name'] }}</span>
                                                        <span class="font-semibold text-gray-900 whitespace-nowrap">&times;{{ $ent['qty'] }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <span class="text-xs text-gray-400 italic">Belum ada master entitlement</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 min-w-[200px]">
                                        @if(!empty($detail['received_items']))
                                            <ul class="space-y-1 text-xs text-green-800">
                                                @foreach($detail['received_items'] as $rec)
                                                    <li class="flex items-center justify-between gap-2">
                                                        <span>
                                                            &check; {{ $rec['name'] }}
                                                            @if(($rec['size'] ?? '-') !== '-')
                                                                <span class="text-gray-500">({{ $rec['size'] }})</span>
                                                            @endif
                                                        </span>
                                                        <span class="font-semibold whitespace-nowrap">&times;{{ $rec['qty'] }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <span class="text-xs text-gray-400 italic">Belum ada barang diterima</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 min-w-[200px]">
                                        @if(!empty($detail['missing_items']))
                                            <ul class="space-y-1 text-xs text-red-700">
                                                @foreach($detail['missing_items'] as $miss)
                                                    <li class="flex items-center justify-between gap-2">
                                                        <span>&bull; {{ $miss['name'] }}</span>
                                                        <span class="font-semibold whitespace-nowrap">Sisa &times;{{ $miss['remaining_qty'] }}</span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @elseif(!empty($detail['entitled_items']))
                                            <x-badge type="success">Semua Lengkap</x-badge>
                                        @else
                                            <span class="text-xs text-gray-400">-</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <x-badge :type="$detail['status_type']">{{ $detail['status_label'] }}</x-badge>
                                        @if(($detail['entitled_total_qty'] ?? 0) > 0)
                                            <div class="mt-2 w-28">
                                                <div class="flex justify-between text-[11px] text-gray-500 mb-0.5">
                                                    <span>{{ $detail['taken_total_qty'] }}/{{ $detail['entitled_total_qty'] }} pcs</span>
                                                    <span>{{ $detail['completion_percent'] }}%</span>
                                                </div>
                                                <div class="w-full bg-gray-200 rounded-full h-1.5">
                                                    <div class="h-1.5 rounded-full {{ $detail['missing_total_qty'] > 0 ? 'bg-amber-500' : 'bg-green-600' }}"
                                                         style="width: {{ min(100, $detail['completion_percent']) }}%"></div>
                                                </div>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if(method_exists($studentDetails, 'links') && $studentDetails->hasPages())
                        <div class="px-5 py-3 border-t border-gray-100">
                            {{ $studentDetails->appends([
                                'tab' => 'student',
                                'period' => $period,
                                'study_program_id' => $studyProgramId,
                                'generation_id' => $generationId,
                                'q' => $search ?? null,
                                'pickup_status' => $pickupStatus ?? null,
                            ])->links() }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
