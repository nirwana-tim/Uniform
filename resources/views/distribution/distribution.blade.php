<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Item Distribution') }}</h2>
            <a href="{{ route('distribution.scan.index') }}" class="inline-flex items-center px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-sm font-medium transition ease-in-out duration-150">
                {{ __('Back') }}
            </a>
        </div>
    </x-slot>

    <div>
        <div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Student Information</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-gray-500">Name</p>
                            <p class="font-medium text-gray-900">{{ $student->name }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">NIM</p>
                            <p class="font-medium text-gray-900">{{ $student->nim }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Gender</p>
                            <p class="font-medium text-gray-900">
                                @if($student->gender === 'L')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-700">Laki-laki</span>
                                @elseif($student->gender === 'P')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-pink-100 text-pink-700">Perempuan</span>
                                @else
                                    <span class="text-gray-400">-</span>
                                @endif
                            </p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Study Program</p>
                            <p class="font-medium text-gray-900">{{ $student->studyProgram->name ?? '-' }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Level / Batch</p>
                            <p class="font-medium text-gray-900">{{ $student->generation->label ?? '-' }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Student Level</p>
                            <p class="font-medium text-gray-900">{{ $student->student_level_label }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">Campus Email</p>
                            <p class="font-medium text-gray-900">{{ $student->email_kampus ?? '-' }}</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Poin 22: Blok Hak Tertunda (Backlog Lintas Semester — Bebas Biaya Selisih Rp 0) --}}
            @if(isset($backlogClaims) && $backlogClaims->isNotEmpty())
                <div class="bg-amber-50 border border-amber-300 rounded-xl shadow-sm mb-6 p-6">
                    <div class="flex items-start justify-between gap-4 mb-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <x-badge type="warning">Klaim Hak Tertunda (Backlog)</x-badge>
                                <x-badge type="success">Bebas Biaya Selisih (Rp 0)</x-badge>
                            </div>
                            <h3 class="text-base font-bold text-amber-900 mt-1.5">Hak Seragam Periode Sebelumnya yang Belum Diambil</h3>
                            <p class="text-xs text-amber-800 mt-0.5">
                                Mahasiswa sudah berstatus <strong>Eligible (Lunas)</strong> pada periode sebelumnya. Seragam tetap dapat diserahkan kapan saja meskipun status semester baru belum lunas. Nilai buku mengikuti harga aktif saat pengambilan.
                            </p>
                        </div>
                    </div>

                    @foreach($backlogClaims as $claimIdx => $claim)
                        @php
                            $claimScheduleId = ($claim['schedule']?->id)
                                ?? ($activeSchedule && $activeSchedule->period === $claim['period'] && (! $activeSchedule->student_level || $activeSchedule->student_level === $claim['student_level'])
                                    ? $activeSchedule->id
                                    : null);
                        @endphp
                        <div class="bg-white rounded-lg border border-amber-200 p-4 mb-4 last:mb-0">
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-gray-900">Periode Asal: {{ $claim['period'] }}</span>
                                    <span class="text-xs text-gray-500">Tingkat: {{ $claim['student_level'] }}</span>
                                    @if(! $claimScheduleId)
                                        <x-badge type="info">Klaim Langsung (Tanpa Jadwal)</x-badge>
                                    @elseif($claim['schedule'] && ($activeSchedule?->id !== $claim['schedule']->id))
                                        <x-badge type="neutral">Jadwal Asal: {{ $claim['schedule']->name }}</x-badge>
                                    @endif
                                </div>
                                <x-badge type="success">Eligible (Paid)</x-badge>
                            </div>

                            <form action="{{ route('distribution.process') }}" method="POST" class="backlog-form">
                                @csrf
                                <input type="hidden" name="student_id" value="{{ $student->id }}">
                                @if($claimScheduleId)
                                    <input type="hidden" name="schedule_id" value="{{ $claimScheduleId }}">
                                @endif
                                <input type="hidden" name="claim_period" value="{{ $claim['period'] }}">
                                <input type="hidden" name="claim_level" value="{{ $claim['student_level'] }}">

                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                                        <thead class="bg-gray-50">
                                            <tr>
                                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Pilih</th>
                                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Barang</th>
                                                <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Harga Buku (Rp)</th>
                                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Ukuran</th>
                                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Sisa Hak</th>
                                                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Stok</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-200">
                                            @foreach($claim['pending_items'] as $pIdx => $pending)
                                                @php
                                                    $pItem = $pending['item'];
                                                    $pBase = $pending['base_code'];
                                                    $pVariants = $variantOptions[$pBase] ?? $pItem->variants ?? collect();
                                                    $profileSize = $studentSizes[$pBase]['size'] ?? ($pVariants->first()?->size ?? 'ALL');
                                                    $pStockMap = $stockInfo[$pBase] ?? [];
                                                    $profileStock = (int) ($pStockMap[$profileSize] ?? 0);
                                                    $fallbackSize = null;
                                                    if ($profileStock <= 0) {
                                                        foreach ($pVariants as $pv) {
                                                            if ((int) ($pStockMap[$pv->size] ?? 0) > 0) {
                                                                $fallbackSize = $pv->size;
                                                                break;
                                                            }
                                                        }
                                                    }
                                                    $defaultSize = $fallbackSize ?? $profileSize;
                                                    $sizeFallbackApplied = $fallbackSize !== null && $fallbackSize !== $profileSize;
                                                    $pStock = (int) ($pStockMap[$defaultSize] ?? 0);
                                                    $pTotalStock = (int) array_sum($pStockMap);
                                                    $pOutOfStock = $pStock <= 0;
                                                    $pPrice = (float) ($itemPrices[$pItem->id] ?? $pItem->selling_price ?? 0);
                                                    $rowKey = $claimIdx.'-'.$pIdx;
                                                @endphp
                                                <tr data-backlog-row="{{ $rowKey }}" class="{{ $pTotalStock <= 0 ? 'bg-gray-50 opacity-60' : '' }}">
                                                    <td class="px-4 py-2.5">
                                                        <input type="checkbox"
                                                            name="items[{{ $pIdx }}][item_id]"
                                                            value="{{ $pItem->id }}"
                                                            {{ $pOutOfStock ? 'disabled' : 'checked' }}
                                                            data-row-key="{{ $rowKey }}"
                                                            data-total-stock="{{ $pTotalStock }}"
                                                            class="backlog-check rounded border-gray-300 text-primary-600 focus:ring-primary-500 disabled:opacity-40">
                                                        <input type="hidden" name="items[{{ $pIdx }}][base_code]" value="{{ $pBase }}" class="backlog-field" data-row-key="{{ $rowKey }}">
                                                        <input type="hidden" name="items[{{ $pIdx }}][expected_size]" value="{{ $defaultSize }}" class="backlog-field" data-row-key="{{ $rowKey }}">
                                                    </td>
                                                    <td class="px-4 py-2.5 font-medium text-gray-900">
                                                        <div>{{ $pItem->name }} <span class="text-xs font-mono text-gray-400">({{ $pItem->code }})</span></div>
                                                        @if($pTotalStock <= 0)
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-700 mt-1">Out of Stock</span>
                                                        @elseif($sizeFallbackApplied)
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-amber-100 text-amber-800 mt-1">Ukuran {{ $profileSize }} habis &rarr; dialihkan ke {{ $defaultSize }}</span>
                                                        @endif
                                                    </td>
                                                    <td class="px-4 py-2.5 text-right tabular-nums text-gray-700">
                                                        Rp {{ number_format($pPrice, 0, ',', '.') }}
                                                    </td>
                                                    <td class="px-4 py-2.5">
                                                        <select name="items[{{ $pIdx }}][actual_size]"
                                                            class="backlog-size backlog-size-field border-gray-300 rounded-md text-xs focus:border-primary-500 focus:ring-primary-500"
                                                            data-row-key="{{ $rowKey }}"
                                                            data-variant-stocks='@json($pStockMap)'
                                                            {{ $pTotalStock <= 0 ? 'disabled' : '' }}>
                                                            @forelse($pVariants as $v)
                                                                <option value="{{ $v->size }}" @selected($defaultSize == $v->size)>{{ $v->size_label ?? $v->size }}</option>
                                                            @empty
                                                                <option value="{{ $defaultSize }}">{{ $defaultSize }}</option>
                                                            @endforelse
                                                        </select>
                                                    </td>
                                                    <td class="px-4 py-2.5">
                                                        <input type="number"
                                                            name="items[{{ $pIdx }}][quantity]"
                                                            value="{{ min($pending['remaining_qty'], max(1, $pStock)) }}"
                                                            min="1"
                                                            max="{{ max(1, min($pending['remaining_qty'], max(1, $pStock))) }}"
                                                            data-remaining-max="{{ $pending['remaining_qty'] }}"
                                                            data-row-key="{{ $rowKey }}"
                                                            class="backlog-qty backlog-field w-16 border-gray-300 rounded-md text-xs focus:border-primary-500 focus:ring-primary-500">
                                                        <span class="text-xs text-gray-500 ml-1">/ {{ $pending['entitled_qty'] }}</span>
                                                    </td>
                                                    <td class="px-4 py-2.5 whitespace-nowrap">
                                                        <span class="text-xs font-medium {{ $pStock > 0 ? 'text-green-600' : 'text-red-600' }}"
                                                              data-backlog-stock-display="{{ $rowKey }}">
                                                            {{ $pStock }} pcs
                                                        </span>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>

                                <div class="mt-3 flex justify-end">
                                    <button type="submit" class="backlog-submit inline-flex items-center px-4 py-2 bg-primary-700 hover:bg-primary-800 text-white rounded-lg text-xs font-semibold uppercase tracking-wider transition disabled:opacity-50 disabled:cursor-not-allowed">
                                        Serahkan Hak Tertunda ({{ $claim['period'] }})
                                    </button>
                                </div>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif

            @if(isset($semesterHistories) && $semesterHistories->isNotEmpty())
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900">Riwayat Hak &amp; Status Pengambilan Per Semester</h3>
                            <p class="text-xs text-gray-500">Ringkasan dinamis seluruh semester mahasiswa (hak, sudah diambil, sisa, serta status pembayaran).</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                        @foreach($semesterHistories->reverse() as $sem)
                            <div class="rounded-lg border {{ $sem['is_current'] ? 'border-primary-200 bg-primary-50/20' : 'border-gray-200 bg-gray-50/50' }} p-3 text-xs">
                                <div class="flex items-center justify-between gap-2 mb-1.5">
                                    <span class="font-semibold text-gray-900">{{ $sem['student_level'] }} {{ filled($sem['period']) ? '· '.$sem['period'] : '' }}</span>
                                    @if($sem['is_eligible'])
                                        <x-badge type="success">Paid</x-badge>
                                    @elseif($sem['eligibility_known'])
                                        <x-badge type="danger">Unpaid</x-badge>
                                    @else
                                        <x-badge type="neutral">Belum Diatur</x-badge>
                                    @endif
                                </div>
                                @if($sem['student_level'] === 'graduated')
                                    <p class="text-gray-500">Status: Lulus (Graduated)</p>
                                @else
                                    <p class="text-gray-600">
                                        Diambil: <strong class="text-green-700">{{ $sem['total_taken'] }}</strong> / {{ $sem['total_entitled'] }} pcs
                                        @if($sem['total_remaining'] > 0)
                                            &middot; Sisa: <strong class="{{ $sem['is_eligible'] ? 'text-amber-700' : 'text-red-600' }}">{{ $sem['total_remaining'] }} pcs</strong>
                                        @else
                                            &middot; <span class="text-green-700 font-medium">Lengkap</span>
                                        @endif
                                    </p>
                                    @if(! $sem['is_eligible'] && $sem['total_remaining'] > 0)
                                        <p class="text-[11px] text-red-600 mt-1">Periode ini masih Unpaid. Lunaskan di menu Eligibility agar sisa item dapat diserahkan.</p>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(isset($availableActiveSchedules) && $availableActiveSchedules->count() > 1)
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm mb-6 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
                        <h3 class="text-sm font-semibold text-gray-900">Pilih Jadwal Aktif ({{ $availableActiveSchedules->count() }} tersedia hari ini)</h3>
                        <span class="text-xs text-gray-500">Klik jadwal untuk berpindah target semester/paket</span>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @foreach($availableActiveSchedules as $sched)
                            @php $isSelectedSched = $activeSchedule && $activeSchedule->id === $sched->id; @endphp
                            <a href="{{ route('distribution.scan.student', ['nim' => $student->nim, 'schedule_id' => $sched->id]) }}"
                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border transition {{ $isSelectedSched ? 'bg-primary-700 text-white border-primary-700' : 'bg-gray-50 text-gray-700 border-gray-200 hover:border-primary-400 hover:bg-primary-50' }}">
                                <span>{{ $sched->name }}</span>
                                @if($sched->student_level)
                                    <span class="opacity-80">({{ $sched->student_level }})</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(!$activeSchedule)
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-center">
                        <p class="text-gray-500">No active distribution schedule for today.</p>
                    </div>
                </div>
            @elseif($eligibility && !$eligibility->is_eligible)
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6">
                        <div class="flex items-center mb-4">
                            <div class="flex-shrink-0 w-10 h-10 rounded-full bg-red-100 flex items-center justify-center">
                                <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/>
                                </svg>
                            </div>
                            <h3 class="ml-3 text-lg font-medium text-red-800">Hak Semester Baru Terkunci (Not Eligible / Unpaid)</h3>
                        </div>
                        <div class="ml-12">
                            <p class="text-sm text-gray-600 mb-3">
                                Mahasiswa ini <span class="font-semibold text-red-600">belum dapat mengambil jatah seragam semester baru</span> karena status pembayaran pada periode <strong>{{ $activeSchedule->period ?? '-' }}</strong> belum lunas.
                            </p>
                            <div class="bg-red-50 border border-red-200 rounded-md p-4 mb-4">
                                <div class="flex items-center">
                                    <span class="text-sm font-medium text-red-800">Status Pembayaran:</span>
                                    <span class="ml-2 text-sm text-red-600">{{ $eligibility->payment_status ?? 'Unpaid' }}</span>
                                </div>
                            </div>
                            <p class="text-xs text-gray-500 mb-4">
                                Selesaikan pembayaran semester baru terlebih dahulu agar hak semester ini terbuka oleh Admin / Finance. Jika mahasiswa memiliki hak tertunda (backlog) dari periode sebelumnya yang sudah lunas, klaim tetap dapat diproses pada blok kuning di atas.
                            </p>
                            <a href="{{ route('distribution.scan.index') }}"
                                class="inline-flex items-center px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-sm font-medium transition ease-in-out duration-150">
                                {{ __('Back to Scan') }}
                            </a>
                        </div>
                    </div>
                </div>
            @elseif(!$eligibility)
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6">
                        <div class="flex items-center mb-4">
                            <div class="flex-shrink-0 w-10 h-10 rounded-full bg-yellow-100 flex items-center justify-center">
                                <svg class="w-6 h-6 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/>
                                </svg>
                            </div>
                            <h3 class="ml-3 text-lg font-medium text-yellow-800">Eligibility Data Not Available</h3>
                        </div>
                        <div class="ml-12">
                            <p class="text-sm text-gray-600 mb-3">
                                Distribution eligibility data for this student is not yet available in the system. Please ensure the data has been imported by admin.
                            </p>
                            <a href="{{ route('distribution.scan.index') }}"
                                class="inline-flex items-center px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-sm font-medium transition ease-in-out duration-150">
                                {{ __('Back to Scan') }}
                            </a>
                        </div>
                    </div>
                </div>
            @elseif(!$student->activeSizeProfile && !($isHistoricalSchedule ?? false))
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6">
                        <div class="flex items-center mb-4">
                            <div class="flex-shrink-0 w-10 h-10 rounded-full bg-yellow-100 flex items-center justify-center">
                                <svg class="w-6 h-6 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/>
                                </svg>
                            </div>
                            <h3 class="ml-3 text-lg font-medium text-yellow-800">Student Has Not Entered Sizes</h3>
                        </div>
                        <div class="ml-12">
                            <p class="text-sm text-gray-600 mb-3">
                                This student <span class="font-semibold text-yellow-600">has not filled in their size profile</span> in their account.
                            </p>
                            <p class="text-xs text-gray-500 mb-4">
                                Please direct the student to log in to the system using their NIM and fill in the size input form before picking up items.
                            </p>
                            <a href="{{ route('distribution.scan.index') }}"
                                class="inline-flex items-center px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-sm font-medium transition ease-in-out duration-150">
                                {{ __('Back to Scan') }}
                            </a>
                        </div>
                    </div>
                </div>
            @elseif(!$entitlement)
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-center">
                        <p class="text-gray-500">This student does not have any item entitlement for the current distribution.</p>
                    </div>
                </div>
            @else
                <form id="regular-distribution-form" action="{{ route('distribution.process') }}" method="POST">
                    @csrf
                    <input type="hidden" name="student_id" value="{{ $student->id }}">
                    <input type="hidden" name="schedule_id" value="{{ $activeSchedule->id }}">
                    @if($isHistoricalSchedule ?? false)
                        @if(filled($activeSchedule->period))
                            <input type="hidden" name="claim_period" value="{{ $activeSchedule->period }}">
                        @endif
                        @if(filled($activeSchedule->student_level))
                            <input type="hidden" name="claim_level" value="{{ $activeSchedule->student_level }}">
                        @endif
                    @endif

                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                        <div class="p-6">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-lg font-medium text-gray-900">Entitled Items</h3>
                                <div class="text-sm text-gray-500">
                                    {{ $activeSchedule->name }} | {{ $activeSchedule->date?->format('d M Y') ?? '-' }}
                                    @if($activeSchedule->start_time && $activeSchedule->end_time)
                                        | {{ $activeSchedule->start_time->format('H:i') }} - {{ $activeSchedule->end_time->format('H:i') }}
                                    @endif
                                </div>
                            </div>

                            @if($scheduleItems->isEmpty())
                                <p class="text-gray-500">No items for this schedule.</p>
                            @else
                                <div class="overflow-x-auto">
                                    <table class="min-w-full divide-y divide-gray-200">
                                        <thead class="bg-gray-50">
                                            <tr>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                                    Check
                                                </th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                                    Item
                                                </th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                                    Gender
                                                </th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                                    Code
                                                </th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                                    Price (Rp)
                                                </th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                                    Input Size
                                                </th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                                    Actual Size
                                                </th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                                    Qty
                                                </th>
                                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                                    Stok
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-white divide-y divide-gray-200">
                                            @foreach($scheduleItems as $index => $item)
                                                @php
                                                    $baseCode       = $item->base_code ?? $item->code;
                                                    $sizeInfo       = $studentSizes[$baseCode] ?? null;
                                                    $expectedSize   = $sizeInfo['size'] ?? '-';
                                                    $expectedLabel  = $sizeInfo['size_label'] ?? $expectedSize;
                                                    $sizeStock      = $stockInfo[$baseCode][$expectedSize] ?? 0;
                                                    $totalStock     = array_sum($stockInfo[$baseCode] ?? []);
                                                    $availableStock = $sizeStock > 0 ? $sizeStock : $totalStock;
                                                    $outOfStock     = $availableStock <= 0;
                                                    $takenQty       = $distributedItems[$baseCode] ?? 0;
                                                    $entitledQty    = $entitledQuantities[$baseCode] ?? 0;
                                                    $alreadyTaken   = $entitledQty > 0 && $takenQty >= $entitledQty;
                                                    $isDisabled     = $outOfStock || $alreadyTaken;
                                                @endphp
                                                <tr class="{{ $isDisabled ? 'bg-gray-50 opacity-60' : '' }}">
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <input type="checkbox"
                                                            name="items[{{ $index }}][item_id]"
                                                            value="{{ $item->id }}"
                                                            class="item-check rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                                            data-index="{{ $index }}"
                                                            data-stock="{{ $availableStock }}"
                                                            data-item-name="{{ $item->name }}"
                                                            {{ $isDisabled ? 'disabled' : '' }}>
                                                        <input type="hidden" name="items[{{ $index }}][expected_size]" value="{{ $expectedSize }}">
                                                        <input type="hidden" name="items[{{ $index }}][base_code]" value="{{ $baseCode }}">
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="text-sm font-medium text-gray-900">{{ $item->name }}</div>
                                                        @if($alreadyTaken)
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-700 mt-1">Already Taken</span>
                                                        @elseif($outOfStock)
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-700 mt-1">Out of Stock</span>
                                                        @endif
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        @if($item->gender === 'L')
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-700">L</span>
                                                        @elseif($item->gender === 'P')
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-pink-100 text-pink-700">P</span>
                                                        @elseif($item->gender === 'U')
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-700">U</span>
                                                        @else
                                                            <span class="text-gray-400">-</span>
                                                        @endif
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="text-sm text-gray-500">{{ $item->code }}</div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="text-sm text-gray-700 tabular-nums">
                                                            {{ number_format($itemPrices[$item->id] ?? 0, 0, ',', '.') }}
                                                        </div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <div class="text-sm text-gray-900">{{ $expectedLabel }}</div>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <select name="items[{{ $index }}][actual_size]"
                                                            class="block w-28 border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500 sm:text-sm item-size"
                                                            data-index="{{ $index }}"
                                                            data-variant-stocks='@json($stockInfo[$baseCode] ?? [])'
                                                            {{ $isDisabled ? 'disabled' : '' }}>
                                                            @forelse(($variantOptions[$baseCode] ?? $item->variants) as $variant)
                                                                <option value="{{ $variant->size }}" {{ $expectedSize == $variant->size ? 'selected' : '' }}>
                                                                    {{ $variant->size_label }}
                                                                </option>
                                                            @empty
                                                                <option value="{{ $expectedSize }}">{{ $expectedLabel }}</option>
                                                            @endforelse
                                                        </select>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        <input type="number" name="items[{{ $index }}][quantity]"
                                                            value="1" min="1" max="{{ max(1, $availableStock) }}"
                                                            class="block w-20 border-gray-300 rounded-md shadow-sm focus:ring-primary-500 focus:border-primary-500 sm:text-sm item-qty"
                                                            data-index="{{ $index }}"
                                                            {{ $isDisabled ? 'disabled' : '' }}>
                                                    </td>
                                                    <td class="px-6 py-4 whitespace-nowrap">
                                                        @php $stockQty = $availableStock; @endphp
                                                        <span class="text-sm font-medium {{ $stockQty > 0 ? 'text-green-600' : 'text-red-600' }}"
                                                              data-stock-display="{{ $index }}">
                                                            {{ $stockQty }} pcs
                                                        </span>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                        <div class="p-6">
                            <x-input-label for="notes" :value="__('Distribution Notes (Optional)')" />
                            <textarea id="notes" name="notes" rows="2" 
                                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 sm:text-sm"
                                placeholder="Contoh: Mahasiswa buru-buru, minta ganti ukuran, dll."></textarea>
                            <p class="mt-1 text-xs text-gray-500">Catatan manual ini akan digabungkan dengan log otomatis dari sistem jika terjadi penundaan/kekurangan barang.</p>
                        </div>
                    </div>

                    @error('items')
                        <x-alert type="error">{{ $message }}</x-alert>
                    @enderror

                    <div class="flex items-center gap-4">
                        <button type="submit" id="submit-btn"
                            class="inline-flex items-center px-4 py-2 bg-green-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-700 focus:bg-green-700 active:bg-green-800 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 transition ease-in-out duration-150 disabled:opacity-50 disabled:cursor-not-allowed"
                            disabled>
                            {{ __('Confirm Distribution') }}
                        </button>
                            <a href="{{ route('distribution.scan.index') }}"
                                class="inline-flex items-center px-4 py-2 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-sm font-medium transition ease-in-out duration-150">
                            {{ __('Cancel') }}
                        </a>
                    </div>
                </form>
            @endif
        </div>
    </div>

    {{-- Partial Pickup Modal --}}
    <div id="partial-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-black/40">
        <div class="bg-white rounded-2xl shadow-xl max-w-sm w-full mx-4 p-6">
            <div class="flex items-center gap-3 mb-4">
                <div class="w-10 h-10 rounded-full bg-amber-100 flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-gray-800">Stok Tidak Mencukupi</h3>
                    <p class="text-xs text-gray-500">Beberapa barang memiliki stok lebih sedikit dari permintaan.</p>
                </div>
            </div>
            <div class="partial-list bg-gray-50 rounded-lg p-3 mb-4 space-y-1"></div>
            <p class="text-xs text-gray-400 mb-4">Stok akan disesuaikan dengan jumlah yang tersedia. Lanjutkan?</p>
            <div class="flex gap-3">
                <button type="button" id="partial-cancel"
                    class="flex-1 px-4 py-2.5 border border-gray-200 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50 transition-colors">
                    Batal
                </button>
                <button type="button" id="partial-confirm"
                    class="flex-1 px-4 py-2.5 bg-amber-600 text-white rounded-lg text-sm font-medium hover:bg-amber-700 transition-colors">
                    Berikan Sebagian
                </button>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Backlog claim forms (can appear even when no active schedule or current period is locked)
            document.querySelectorAll('.backlog-form').forEach(function (backlogForm) {
                const bChecks = backlogForm.querySelectorAll('.backlog-check');
                const bSubmit = backlogForm.querySelector('.backlog-submit');

                function updateBacklogSubmitState() {
                    if (!bSubmit) return;
                    const anyChecked = Array.from(bChecks).some(cb => cb.checked && !cb.disabled);
                    bSubmit.disabled = !anyChecked;
                }

                function syncRowEnabled(cb) {
                    const rowKey = cb.dataset.rowKey;
                    const rowFields = backlogForm.querySelectorAll(`.backlog-field[data-row-key="${rowKey}"]`);
                    const sizeSelect = backlogForm.querySelector(`.backlog-size[data-row-key="${rowKey}"]`);
                    const active = cb.checked && !cb.disabled;

                    rowFields.forEach(function (el) {
                        el.disabled = !active;
                    });
                    if (sizeSelect) {
                        const totalStock = parseInt(cb.dataset.totalStock || '0', 10);
                        sizeSelect.disabled = totalStock <= 0;
                        if (active) {
                            sizeSelect.disabled = false;
                        }
                    }
                }

                function syncBacklogRowStock(rowKey) {
                    const cb = backlogForm.querySelector(`.backlog-check[data-row-key="${rowKey}"]`);
                    const sizeSelect = backlogForm.querySelector(`.backlog-size[data-row-key="${rowKey}"]`);
                    const qtyInput = backlogForm.querySelector(`.backlog-qty[data-row-key="${rowKey}"]`);
                    const stockBadge = backlogForm.querySelector(`[data-backlog-stock-display="${rowKey}"]`);
                    if (!sizeSelect) return;

                    let stockMap = {};
                    try {
                        stockMap = JSON.parse(sizeSelect.dataset.variantStocks || '{}');
                    } catch (_) {
                        stockMap = {};
                    }
                    const selectedSize = sizeSelect.value;
                    const resolvedStock = Object.prototype.hasOwnProperty.call(stockMap, selectedSize)
                        ? parseInt(stockMap[selectedSize] || '0', 10)
                        : 0;

                    if (cb) {
                        if (resolvedStock <= 0) {
                            cb.checked = false;
                            cb.disabled = true;
                        } else {
                            cb.disabled = false;
                            cb.checked = true;
                        }
                        syncRowEnabled(cb);
                    }

                    if (qtyInput) {
                        const remainingMax = parseInt(qtyInput.dataset.remainingMax || '1', 10);
                        const allowedMax = Math.max(1, Math.min(remainingMax, Math.max(1, resolvedStock)));
                        qtyInput.max = String(allowedMax);
                        if (parseInt(qtyInput.value || '1', 10) > allowedMax) {
                            qtyInput.value = String(allowedMax);
                        }
                    }
                    if (stockBadge) {
                        stockBadge.textContent = `${resolvedStock} pcs`;
                        stockBadge.classList.toggle('text-green-600', resolvedStock > 0);
                        stockBadge.classList.toggle('text-red-600', resolvedStock <= 0);
                    }
                    updateBacklogSubmitState();
                }

                bChecks.forEach(function (cb) {
                    const rowKey = cb.dataset.rowKey;
                    const sizeSelect = backlogForm.querySelector(`.backlog-size[data-row-key="${rowKey}"]`);

                    cb.addEventListener('change', function () {
                        syncRowEnabled(cb);
                        updateBacklogSubmitState();
                    });

                    if (sizeSelect) {
                        sizeSelect.addEventListener('change', function () {
                            syncBacklogRowStock(rowKey);
                        });
                    }

                    syncRowEnabled(cb);
                });

                updateBacklogSubmitState();
            });

            const form = document.getElementById('regular-distribution-form');
            const submitBtn = document.getElementById('submit-btn');
            const partialModal = document.getElementById('partial-modal');
            if (!form) return;

            const checkboxes = form.querySelectorAll('.item-check');

            function updateSubmitState() {
                if (!submitBtn) return;
                const anyChecked = Array.from(checkboxes).some(cb => cb.checked);
                submitBtn.disabled = !anyChecked;
            }

            function syncRowStock(cb, sizeSelect, qtyInput, stockBadge) {
                if (!sizeSelect) return;
                let stockMap = {};
                try {
                    stockMap = JSON.parse(sizeSelect.dataset.variantStocks || '{}');
                } catch (_) {
                    stockMap = {};
                }
                const selectedSize = sizeSelect.value;
                const hasSpecific = Object.prototype.hasOwnProperty.call(stockMap, selectedSize);
                const resolvedStock = hasSpecific ? parseInt(stockMap[selectedSize] || '0', 10) : 0;

                cb.dataset.stock = String(resolvedStock);
                if (qtyInput) {
                    qtyInput.max = String(Math.max(1, resolvedStock));
                }
                if (stockBadge) {
                    stockBadge.textContent = `${resolvedStock} pcs`;
                    stockBadge.classList.toggle('text-green-600', resolvedStock > 0);
                    stockBadge.classList.toggle('text-red-600', resolvedStock <= 0);
                }
            }

            checkboxes.forEach(function (cb) {
                const index = cb.dataset.index;
                const sizeSelect = form.querySelector(`.item-size[data-index="${index}"]`);
                const qtyInput = form.querySelector(`.item-qty[data-index="${index}"]`);
                const stockBadge = form.querySelector(`[data-stock-display="${index}"]`);

                cb.addEventListener('change', function () {
                    if (sizeSelect) sizeSelect.disabled = !this.checked;
                    if (qtyInput) qtyInput.disabled = !this.checked;
                    if (this.checked) {
                        syncRowStock(cb, sizeSelect, qtyInput, stockBadge);
                    }
                    updateSubmitState();
                });

                if (sizeSelect) {
                    sizeSelect.addEventListener('change', function () {
                        syncRowStock(cb, sizeSelect, qtyInput, stockBadge);
                    });
                    sizeSelect.disabled = true;
                }
                if (qtyInput) qtyInput.disabled = true;
            });

            updateSubmitState();

            if (partialModal) {
                form.addEventListener('submit', function (e) {
                    const understocked = [];

                    checkboxes.forEach(function (cb) {
                        if (!cb.checked) return;
                        const idx = cb.dataset.index;
                        const qty = parseInt(form.querySelector(`.item-qty[data-index="${idx}"]`)?.value || '0', 10);
                        const stock = parseInt(cb.dataset.stock || '0', 10);
                        if (qty > stock) {
                            understocked.push({
                                name: cb.dataset.itemName || '',
                                qty,
                                stock
                            });
                        }
                    });

                    if (understocked.length > 0) {
                        e.preventDefault();
                        const list = partialModal.querySelector('.partial-list');
                        list.innerHTML = '';
                        understocked.forEach(function (u) {
                            const row = document.createElement('div');
                            row.className = 'flex justify-between text-sm py-1 border-b border-gray-100 last:border-0';
                            const nameSpan = document.createElement('span');
                            nameSpan.className = 'text-gray-700';
                            nameSpan.textContent = u.name;
                            const detailSpan = document.createElement('span');
                            detailSpan.className = 'text-gray-500';
                            detailSpan.textContent = `minta ${u.qty}, stok ${u.stock}`;
                            row.appendChild(nameSpan);
                            row.appendChild(detailSpan);
                            list.appendChild(row);
                        });
                        partialModal.classList.remove('hidden');
                        partialModal.classList.add('flex');
                    }
                });

                document.getElementById('partial-cancel')?.addEventListener('click', function () {
                    partialModal.classList.add('hidden');
                    partialModal.classList.remove('flex');
                });

                document.getElementById('partial-confirm')?.addEventListener('click', function () {
                    checkboxes.forEach(function (cb) {
                        if (!cb.checked) return;
                        const idx = cb.dataset.index;
                        const qtyInput = form.querySelector(`.item-qty[data-index="${idx}"]`);
                        const stock = parseInt(cb.dataset.stock || '0', 10);
                        if (stock <= 0) {
                            cb.checked = false;
                            if (qtyInput) {
                                qtyInput.value = 0;
                                qtyInput.disabled = true;
                            }
                            return;
                        }
                        if (qtyInput && parseInt(qtyInput.value || '0', 10) > stock) {
                            qtyInput.value = stock;
                        }
                    });
                    partialModal.classList.add('hidden');
                    partialModal.classList.remove('flex');
                    if (Array.from(checkboxes).some(cb => cb.checked)) {
                        HTMLFormElement.prototype.submit.call(form);
                    }
                });
            }
        });
    </script>
    @endpush
</x-app-layout>
