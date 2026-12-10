{{-- Histori Hak & Pengambilan Per Semester --}}
<div class="mt-8 pt-4 border-t border-gray-200 space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h3 class="text-sm font-semibold text-gray-800">Histori Hak &amp; Pengambilan Per Semester</h3>
            <p class="text-xs text-gray-500 mt-0.5">Riwayat item hak mahasiswa per semester/periode beserta rincian yang sudah diambil dan yang belum diambil.</p>
        </div>
        @if($student->entitlement_code)
            <span class="text-xs text-gray-500">
                Kode Aktif: <strong class="font-mono text-gray-800">{{ $student->entitlement_code }}</strong>
            </span>
        @endif
    </div>

    @forelse($semesterHistories->reverse() as $sem)
        <div class="rounded-xl border {{ $sem['is_current'] ? 'border-primary-200 bg-primary-50/20' : 'border-gray-200 bg-white' }} overflow-hidden">
            <div class="px-4 py-3 bg-gray-50 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold text-gray-900">{{ $sem['student_level'] }}</span>
                    @if(filled($sem['period']))
                        <x-badge type="primary">{{ $sem['period'] }}</x-badge>
                    @endif
                    @if($sem['is_current'])
                        <x-badge type="info">Semester Saat Ini</x-badge>
                    @endif
                    @if($sem['promoted_from_level'])
                        <span class="text-xs text-gray-500">
                            (Promote dari {{ $sem['promoted_from_level'] }}{{ $sem['promoted_at'] ? ' &middot; '.\Carbon\Carbon::parse($sem['promoted_at'])->format('d/m/Y') : '' }})
                        </span>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if($sem['entitlement_code'])
                        <span class="text-xs font-mono text-gray-500">{{ $sem['entitlement_code'] }}</span>
                    @endif
                    @if($sem['is_eligible'])
                        <x-badge type="success">Eligible (Paid)</x-badge>
                    @elseif($sem['eligibility_known'])
                        <x-badge type="danger">Not Eligible (Unpaid)</x-badge>
                    @else
                        <x-badge type="neutral">Status Belum Diatur</x-badge>
                    @endif
                </div>
            </div>

            @if($sem['student_level'] === 'graduated')
                <div class="p-4 text-sm text-gray-600">Mahasiswa telah berstatus <strong>Lulus (Graduated)</strong>.</div>
            @elseif($sem['items']->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50/70">
                            <tr>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Item Hak</th>
                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Kode</th>
                                <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Dapat (Hak)</th>
                                <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Sudah Ambil</th>
                                <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Belum Ambil</th>
                                <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            @foreach($sem['items'] as $row)
                                <tr>
                                    <td class="px-4 py-2 text-sm text-gray-900">
                                        <div>{{ $row['item_name'] }}</div>
                                        @if(! empty($row['details']))
                                            <div class="text-xs text-gray-500 mt-0.5">
                                                @foreach($row['details'] as $detail)
                                                    <span class="inline-block mr-2">
                                                        &bull; {{ $detail['quantity'] }}x{{ ($detail['size'] ?? '-') !== '-' ? ' ('.$detail['size'].')' : '' }} tgl {{ $detail['date'] }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 text-sm font-mono text-gray-500">{{ $row['base_code'] }}</td>
                                    <td class="px-4 py-2 text-sm text-center font-medium text-gray-900">{{ $row['entitled_qty'] }}</td>
                                    <td class="px-4 py-2 text-sm text-center font-semibold text-green-700">{{ $row['taken_qty'] }}</td>
                                    <td class="px-4 py-2 text-sm text-center font-semibold {{ $row['remaining_qty'] > 0 ? 'text-red-600' : 'text-gray-400' }}">
                                        {{ $row['remaining_qty'] }}
                                    </td>
                                    <td class="px-4 py-2 text-sm text-center">
                                        <x-badge :type="$row['badge_type']">{{ $row['status'] }}</x-badge>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-4 text-sm text-gray-500 italic">
                    Tidak ada daftar hak barang untuk level {{ $sem['student_level'] }} ({{ $sem['entitlement_code'] ?? '-' }}).
                </div>
            @endif
        </div>
    @empty
        <div class="p-4 bg-gray-50 border rounded-lg">
            <p class="text-sm text-gray-500 italic">Belum ada data histori semester atau hak barang mahasiswa.</p>
        </div>
    @endforelse
</div>