<x-app-layout>
    <div>
        <div class="space-y-6">
            <x-page-header
                title="Monitoring Belum Ambil Seragam & Blasting Reminder"
                subtitle="Pantau mahasiswa berstatus Lunas (Eligible) yang belum mengambil atau baru mengambil sebagian seragam (termasuk hak tertunda / backlog) lalu kirim pengingat email lengkap berisi Tanggal, Jam, Lokasi & QR Code."
            />

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <x-stat-card title="Total Belum Lengkap" :value="$totalUnclaimed" color="primary" />
                <x-stat-card title="Belum Ambil Sama Sekali" :value="$totalNotTaken" color="warning" />
                <x-stat-card title="Baru Ambil Sebagian (Partial)" :value="$totalPartial" color="info" />
            </div>

            {{-- Filter Bar --}}
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <form method="GET" action="{{ route('distribution.pickup-reminder.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Cari NIM / Nama</label>
                        <input type="text" name="q" value="{{ $search }}" placeholder="Ketik NIM atau nama..." class="w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Periode SY</label>
                        <select name="period" class="w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                            <option value="">Semua Periode SY (Termasuk Backlog)</option>
                            @foreach($periods as $p)
                                <option value="{{ $p }}" @selected($period === $p)>{{ $p }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Program Studi</label>
                        <select name="study_program_id" class="w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                            <option value="">Semua Prodi</option>
                            @foreach($studyPrograms as $sp)
                                <option value="{{ $sp->id }}" @selected($studyProgramId === $sp->id)>{{ $sp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Angkatan</label>
                        <select name="generation_id" class="w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                            <option value="">Semua Angkatan</option>
                            @foreach($generations ?? [] as $gen)
                                <option value="{{ $gen->id }}" @selected($generationId === $gen->id)>{{ $gen->label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Status Ambil</label>
                        <select name="status" class="w-full border-gray-300 rounded-md shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                            <option value="">Semua (Belum + Sebagian)</option>
                            <option value="not_taken" @selected($statusFilter === 'not_taken')>Belum Ambil</option>
                            <option value="partial" @selected($statusFilter === 'partial')>Sebagian</option>
                        </select>
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="px-4 py-2 bg-primary-700 text-white hover:bg-primary-800 rounded-lg text-sm font-medium transition">Filter</button>
                        <a href="{{ route('distribution.pickup-reminder.index') }}" class="px-3 py-2 border border-gray-300 text-gray-700 hover:bg-gray-50 rounded-lg text-sm font-medium transition">Reset</a>
                    </div>
                </form>
            </div>

            {{-- Blasting Reminder Form + Student Table --}}
            <form method="POST" action="{{ route('distribution.pickup-reminder.blast') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="q" value="{{ $search }}">
                <input type="hidden" name="period" value="{{ $period }}">
                <input type="hidden" name="study_program_id" value="{{ $studyProgramId }}">
                <input type="hidden" name="generation_id" value="{{ $generationId }}">
                <input type="hidden" name="status" value="{{ $statusFilter }}">

                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                    <h3 class="text-sm font-semibold text-gray-900 mb-3">Pengaturan Informasi Email Blasting Reminder</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <x-input-label for="pickup_date" value="Tanggal Pengambilan *" />
                            <x-text-input id="pickup_date" name="pickup_date" type="text" class="mt-1 block w-full text-sm" :value="old('pickup_date', now()->format('d M Y').' s/d '.now()->addDays(5)->format('d M Y'))" placeholder="Contoh: Senin-Jumat, 10-14 Des 2026" required />
                            <x-input-error :messages="$errors->get('pickup_date')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="pickup_time" value="Jam Operasional *" />
                            <x-text-input id="pickup_time" name="pickup_time" type="text" class="mt-1 block w-full text-sm" :value="old('pickup_time', '09:00 - 15:00 WIB')" placeholder="Contoh: 09:00 - 15:00 WIB" required />
                            <x-input-error :messages="$errors->get('pickup_time')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="pickup_location" value="Lokasi Pengambilan *" />
                            <x-text-input id="pickup_location" name="pickup_location" type="text" class="mt-1 block w-full text-sm" :value="old('pickup_location', 'Konter Distribusi Logistik Horizon')" placeholder="Contoh: Gedung B Lt. 1, Konter Gudang" required />
                            <x-input-error :messages="$errors->get('pickup_location')" class="mt-1" />
                        </div>
                        <div class="md:col-span-3 flex flex-col sm:flex-row sm:items-end gap-3">
                            <div class="flex-1">
                                <x-input-label for="custom_message" value="Pesan Tambahan (Opsional)" />
                                <x-text-input id="custom_message" name="custom_message" type="text" class="mt-1 block w-full text-sm" :value="old('custom_message')" placeholder="Contoh: Harap membawa KTM/QR Code saat mengambil seragam." />
                            </div>
                            <button type="submit"
                                    onclick="return confirm('Kirim blasting email pengingat ke mahasiswa yang dipilih / seluruh daftar tersaring?')"
                                    class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-primary-700 text-white hover:bg-primary-800 rounded-lg text-sm font-semibold transition shadow-sm">
                                Kirim Blasting Reminder
                            </button>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">
                                        <input type="checkbox" id="check-all-reminder" class="rounded border-gray-300">
                                    </th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">NIM & Nama</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Prodi / Angkatan</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Periode SY</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Sisa Barang</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Terakhir Diingatkan</th>
                                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                @forelse($unclaimed as $row)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3">
                                            <input type="checkbox" name="targets[]" value="{{ $row['student']->id }}|{{ $row['period'] }}" class="reminder-cb rounded border-gray-300">
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="text-sm font-semibold text-gray-900">{{ $row['student']->name }}</div>
                                            <div class="text-xs font-mono text-gray-500">{{ $row['student']->nim }} &middot; {{ $row['student']->resolveNotificationEmail() ?? 'Tanpa email' }}</div>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            <div>{{ $row['student']->studyProgram?->name ?? '-' }}</div>
                                            <div class="text-xs text-gray-400">{{ $row['student']->generation?->label ?? '-' }} &middot; {{ $row['student_level'] }}</div>
                                        </td>
                                        <td class="px-4 py-3 text-sm">
                                            <x-badge type="primary">{{ $row['period'] }}</x-badge>
                                        </td>
                                        <td class="px-4 py-3 text-xs text-gray-700">
                                            @foreach($row['pending_items'] as $item)
                                                <div>&bull; {{ $item['name'] }} ({{ $item['size'] }}) &times; {{ $item['remaining_qty'] }}</div>
                                            @endforeach
                                        </td>
                                        <td class="px-4 py-3 text-sm">
                                            @if($row['status'] === 'partial')
                                                <x-badge type="info">Sebagian ({{ $row['total_taken'] }}/{{ $row['total_entitled'] }})</x-badge>
                                            @else
                                                <x-badge type="warning">Belum Ambil</x-badge>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-xs text-gray-500">
                                            {{ $row['last_reminded_at'] ? \Illuminate\Support\Carbon::parse($row['last_reminded_at'])->format('d/m/Y H:i') : 'Belum pernah' }}
                                        </td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            <button type="button"
                                                    data-url="{{ route('distribution.pickup-reminder.send', $row['student']) }}"
                                                    data-period="{{ $row['period'] }}"
                                                    data-name="{{ $row['student']->name }}"
                                                    onclick="sendSingleReminder(this)"
                                                    class="inline-flex items-center px-3 py-1.5 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-xs font-medium transition">
                                                Kirim
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="px-6 py-8">
                                            <x-empty-state title="Semua Mahasiswa Eligible Sudah Mengambil" description="Tidak ditemukan mahasiswa eligible dengan item tertunda untuk filter saat ini." />
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if(method_exists($unclaimed, 'links') && $unclaimed->hasPages())
                        <div class="px-5 py-3 border-t border-gray-100">
                            {{ $unclaimed->links() }}
                        </div>
                    @endif
                </div>
            </form>

            {{-- Dedicated Form for Single Reminder Dispatch --}}
            <form id="single-reminder-form" method="POST" action="" class="hidden">
                @csrf
                <input type="hidden" name="period" id="sr-period">
                <input type="hidden" name="pickup_date" id="sr-date">
                <input type="hidden" name="pickup_time" id="sr-time">
                <input type="hidden" name="pickup_location" id="sr-location">
                <input type="hidden" name="custom_message" id="sr-message">
            </form>
        </div>
    </div>

    @push('scripts')
    <script>
        document.getElementById('check-all-reminder')?.addEventListener('change', function () {
            document.querySelectorAll('.reminder-cb').forEach(cb => cb.checked = this.checked);
        });

        function sendSingleReminder(btn) {
            const actionUrl = btn.dataset.url;
            const period = btn.dataset.period;
            const studentName = btn.dataset.name;
            if (!confirm(`Kirim email pengingat ke ${studentName} (${period})?`)) return;
            const form = document.getElementById('single-reminder-form');
            form.action = actionUrl;
            document.getElementById('sr-period').value = period;
            document.getElementById('sr-date').value = document.getElementById('pickup_date')?.value || '';
            document.getElementById('sr-time').value = document.getElementById('pickup_time')?.value || '';
            document.getElementById('sr-location').value = document.getElementById('pickup_location')?.value || '';
            document.getElementById('sr-message').value = document.getElementById('custom_message')?.value || '';
            form.submit();
        }
    </script>
    @endpush
</x-app-layout>
