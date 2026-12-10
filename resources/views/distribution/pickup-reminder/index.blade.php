<x-app-layout>
    <div class="space-y-6">
        <x-page-header
            title="Monitoring Belum Ambil Seragam & Blasting Reminder"
            subtitle="Pantau mahasiswa berstatus Lunas (Eligible) yang belum mengambil atau baru mengambil sebagian seragam (termasuk hak tertunda / backlog) lalu kirim pengingat email lengkap berisi Tanggal, Jam, Lokasi & QR Code."
        />

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <x-stat-card
                title="Total Belum Lengkap"
                :value="$totalUnclaimed"
                color="primary"
                icon-path="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"
            />
            <x-stat-card
                title="Belum Ambil Sama Sekali"
                :value="$totalNotTaken"
                color="warning"
                icon-path="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"
            />
            <x-stat-card
                title="Baru Ambil Sebagian (Partial)"
                :value="$totalPartial"
                color="info"
                icon-path="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"
            />
        </div>

        {{-- Filter Bar --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <form method="GET" action="{{ route('distribution.pickup-reminder.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4 items-end">
                <div class="lg:col-span-3">
                    <label for="filter_q" class="block text-xs font-medium text-gray-600 mb-1">Cari NIM / Nama</label>
                    <input id="filter_q" type="text" name="q" value="{{ $search }}" placeholder="Ketik NIM atau nama..."
                           class="w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                </div>
                <div class="lg:col-span-3">
                    <label for="filter_period" class="block text-xs font-medium text-gray-600 mb-1">Periode SY</label>
                    <select id="filter_period" name="period"
                            class="w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        <option value="">{{ blank($periods) ? 'Semua Periode SY (-)' : 'Semua Periode SY (Termasuk Backlog)' }}</option>
                        @foreach($periods as $p)
                            <option value="{{ $p }}" @selected($period === $p)>{{ $p }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="filter_prodi" class="block text-xs font-medium text-gray-600 mb-1">Program Studi</label>
                    <select id="filter_prodi" name="study_program_id"
                            class="w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        <option value="">{{ blank($studyPrograms) ? 'Semua Prodi (-)' : 'Semua Prodi' }}</option>
                        @foreach($studyPrograms as $sp)
                            <option value="{{ $sp->id }}" @selected($studyProgramId === $sp->id)>{{ $sp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="filter_gen" class="block text-xs font-medium text-gray-600 mb-1">Angkatan</label>
                    <select id="filter_gen" name="generation_id"
                            class="w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        <option value="">{{ blank($generations) ? 'Semua Angkatan (-)' : 'Semua Angkatan' }}</option>
                        @foreach($generations ?? [] as $gen)
                            <option value="{{ $gen->id }}" @selected($generationId === $gen->id)>{{ $gen->label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="filter_status" class="block text-xs font-medium text-gray-600 mb-1">Status Ambil</label>
                    <select id="filter_status" name="status"
                            class="w-full border-gray-300 rounded-lg shadow-sm text-sm focus:border-primary-500 focus:ring-primary-500">
                        <option value="">Semua (Belum + Sebagian)</option>
                        <option value="not_taken" @selected($statusFilter === 'not_taken')>Belum Ambil</option>
                        <option value="partial" @selected($statusFilter === 'partial')>Sebagian</option>
                    </select>
                </div>

                <div class="sm:col-span-2 lg:col-span-12 flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-gray-100">
                    <p class="text-xs text-gray-500">
                        Menampilkan <span class="font-semibold text-gray-700">{{ $unclaimed->count() }}</span> dari <span class="font-semibold text-gray-700">{{ $totalUnclaimed }}</span> mahasiswa eligible dengan seragam tertunda.
                    </p>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('distribution.pickup-reminder.index') }}"
                           class="px-4 py-2 border border-gray-300 text-gray-700 hover:bg-gray-50 rounded-lg text-sm font-medium transition">
                            Reset
                        </a>
                        <button type="submit"
                                class="px-4 py-2 bg-primary-700 text-white hover:bg-primary-800 rounded-lg text-sm font-medium transition">
                            Filter
                        </button>
                    </div>
                </div>
            </form>
        </div>

        {{-- Blasting Reminder Form + Student Table --}}
        <form method="POST"
              action="{{ route('distribution.pickup-reminder.blast') }}"
              x-data="{
                  selectedCount: 0,
                  enabledCount: 0,
                  totalFiltered: {{ (int) $totalUnclaimed }},
                  targetMode: 'all',
                  submitting: false,
                  init() {
                      this.syncSelection(false);
                  },
                  syncSelection(autoSwitch = true) {
                      const tbody = this.$refs.tbody;
                      const allBox = this.$refs.checkAll;
                      const enabledBoxes = tbody ? Array.from(tbody.querySelectorAll('.reminder-cb:not(:disabled)')) : [];
                      const checkedBoxes = enabledBoxes.filter(cb => cb.checked);
                      this.enabledCount = enabledBoxes.length;
                      this.selectedCount = checkedBoxes.length;

                      if (autoSwitch) {
                          this.targetMode = this.selectedCount > 0 ? 'selected' : 'all';
                      }

                      if (allBox) {
                          allBox.checked = enabledBoxes.length > 0 && this.selectedCount === enabledBoxes.length;
                          allBox.indeterminate = this.selectedCount > 0 && this.selectedCount < enabledBoxes.length;
                      }
                  },
                  toggleAll(checked) {
                      const tbody = this.$refs.tbody;
                      if (!tbody) return;
                      tbody.querySelectorAll('.reminder-cb:not(:disabled)').forEach(cb => {
                          cb.checked = checked;
                      });
                      this.syncSelection(true);
                  },
                  confirmBlast(e) {
                      if (this.totalFiltered === 0 || this.submitting) {
                          e.preventDefault();
                          return;
                      }
                      if (this.targetMode === 'selected' && this.selectedCount === 0) {
                          e.preventDefault();
                          alert('Pilih minimal satu mahasiswa dari tabel terlebih dahulu.');
                          return;
                      }
                      const targetDesc = this.targetMode === 'selected'
                          ? `${this.selectedCount} mahasiswa yang dipilih`
                          : `seluruh ${this.totalFiltered} mahasiswa hasil filter saat ini`;
                      if (!confirm(`Kirim blasting email pengingat ke ${targetDesc}?`)) {
                          e.preventDefault();
                          return;
                      }
                      this.submitting = true;
                  }
              }"
              @submit="confirmBlast($event)"
              class="space-y-4">
            @csrf
            <input type="hidden" name="q" value="{{ $search }}">
            <input type="hidden" name="period" value="{{ $period }}">
            <input type="hidden" name="study_program_id" value="{{ $studyProgramId }}">
            <input type="hidden" name="generation_id" value="{{ $generationId }}">
            <input type="hidden" name="status" value="{{ $statusFilter }}">

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <div class="flex flex-wrap items-start justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900">Pengaturan Informasi Email Blasting Reminder</h3>
                        <p class="text-xs text-gray-500 mt-0.5">Nilai Tanggal, Jam, Lokasi &amp; Pesan di bawah juga otomatis digunakan saat klik tombol <strong>Kirim</strong> per mahasiswa di tabel.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <x-input-label for="pickup_date" value="Tanggal Pengambilan" :required="true" />
                        <x-text-input id="pickup_date" name="pickup_date" type="text" class="mt-1 block w-full text-sm rounded-lg" :value="old('pickup_date', now()->format('d M Y').' s/d '.now()->addDays(5)->format('d M Y'))" placeholder="Contoh: Senin-Jumat, 10-14 Des 2026" required />
                        <x-input-error :messages="$errors->get('pickup_date')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="pickup_time" value="Jam Operasional" :required="true" />
                        <x-text-input id="pickup_time" name="pickup_time" type="text" class="mt-1 block w-full text-sm rounded-lg" :value="old('pickup_time', '09:00 - 15:00 WIB')" placeholder="Contoh: 09:00 - 15:00 WIB" required />
                        <x-input-error :messages="$errors->get('pickup_time')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="pickup_location" value="Lokasi Pengambilan" :required="true" />
                        <x-text-input id="pickup_location" name="pickup_location" type="text" class="mt-1 block w-full text-sm rounded-lg" :value="old('pickup_location', 'Konter Distribusi Logistik Horizon')" placeholder="Contoh: Gedung B Lt. 1, Konter Gudang" required />
                        <x-input-error :messages="$errors->get('pickup_location')" class="mt-1" />
                    </div>
                    <div class="md:col-span-3">
                        <x-input-label for="custom_message" value="Pesan Tambahan (Opsional)" />
                        <x-text-input id="custom_message" name="custom_message" type="text" class="mt-1 block w-full text-sm rounded-lg" :value="old('custom_message')" placeholder="Contoh: Harap membawa KTM/QR Code saat mengambil seragam." />
                        <x-input-error :messages="$errors->get('custom_message')" class="mt-1" />
                    </div>
                </div>

                <div class="mt-4 pt-4 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-3 text-xs">
                        @if($totalUnclaimed === 0)
                            <span class="text-gray-500">Tidak ada mahasiswa yang memenuhi filter untuk dikirimi pengingat.</span>
                        @else
                            <label class="inline-flex items-center gap-1.5 cursor-pointer text-gray-700">
                                <input type="radio" name="target_mode" value="all" x-model="targetMode"
                                       class="text-primary-700 focus:ring-primary-500 border-gray-300">
                                <span>Semua hasil filter (<strong x-text="totalFiltered"></strong> mahasiswa)</span>
                            </label>
                            <label class="inline-flex items-center gap-1.5 cursor-pointer text-gray-700">
                                <input type="radio" name="target_mode" value="selected" x-model="targetMode"
                                       class="text-primary-700 focus:ring-primary-500 border-gray-300">
                                <span>Hanya yang dicentang (<strong x-text="selectedCount"></strong> dipilih)</span>
                            </label>
                        @endif
                        <x-input-error :messages="$errors->get('targets')" class="mt-0" />
                    </div>

                    <button type="submit"
                            :disabled="totalFiltered === 0 || submitting || (targetMode === 'selected' && selectedCount === 0)"
                            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-primary-700 text-white hover:bg-primary-800 disabled:opacity-50 disabled:cursor-not-allowed rounded-lg text-sm font-semibold transition shadow-sm flex-shrink-0">
                        <span x-show="!submitting">Kirim Blasting Reminder</span>
                        <span x-show="submitting" x-cloak>Mengirim Email...</span>
                    </button>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider w-10">
                                    <input type="checkbox"
                                           id="check-all-reminder"
                                           x-ref="checkAll"
                                           aria-label="Pilih semua mahasiswa yang memiliki email di halaman ini"
                                           @change="toggleAll($event.target.checked)"
                                           :disabled="enabledCount === 0"
                                           class="rounded border-gray-300 text-primary-700 focus:ring-primary-500 disabled:opacity-40">
                                </th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">NIM &amp; Nama</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Prodi / Angkatan</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Periode SY</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Sisa Barang</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Status</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Terakhir Diingatkan</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody x-ref="tbody" class="bg-white divide-y divide-gray-200">
                            @forelse($unclaimed as $row)
                                @php
                                    $email = $row['student']->resolveNotificationEmail();
                                @endphp
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="px-4 py-3 align-top">
                                        <input type="checkbox"
                                               name="targets[]"
                                               value="{{ $row['student']->id }}|{{ $row['period'] }}"
                                               aria-label="Pilih {{ $row['student']->name }}"
                                               @change="syncSelection()"
                                               @disabled(! $email)
                                               class="reminder-cb rounded border-gray-300 text-primary-700 focus:ring-primary-500 disabled:opacity-40 disabled:cursor-not-allowed">
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        <div class="text-sm font-semibold text-gray-900">{{ $row['student']->name }}</div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs font-mono text-gray-600">
                                            <span>{{ $row['student']->nim }}</span>
                                            <span class="text-gray-300">&middot;</span>
                                            @if($email)
                                                <span>{{ $email }}</span>
                                            @else
                                                <x-badge type="danger">Tanpa email</x-badge>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 align-top text-sm text-gray-700">
                                        <div>{{ $row['student']->studyProgram?->name ?? '-' }}</div>
                                        <div class="text-xs text-gray-500 mt-0.5">{{ $row['student']->generation?->label ?? '-' }} &middot; {{ $row['student_level'] ?: '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3 align-top whitespace-nowrap text-sm">
                                        <x-badge type="primary">{{ $row['period'] ?: '-' }}</x-badge>
                                    </td>
                                    <td class="px-4 py-3 align-top text-xs text-gray-700 min-w-[200px]">
                                        <ul class="space-y-1">
                                            @foreach($row['pending_items'] as $item)
                                                <li class="flex items-start gap-1.5">
                                                    <span class="text-primary-700 font-bold leading-tight">&bull;</span>
                                                    <span>
                                                        {{ $item['name'] }}
                                                        @if(($item['size'] ?? '-') !== '-')
                                                            <span class="text-gray-500">({{ $item['size'] }})</span>
                                                        @endif
                                                        <span class="font-semibold text-gray-900">&times; {{ $item['remaining_qty'] }}</span>
                                                    </span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </td>
                                    <td class="px-4 py-3 align-top whitespace-nowrap text-sm">
                                        @if($row['status'] === 'partial')
                                            <x-badge type="info">Sebagian ({{ $row['total_taken'] }}/{{ $row['total_entitled'] }})</x-badge>
                                        @else
                                            <x-badge type="warning">Belum Ambil</x-badge>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 align-top whitespace-nowrap text-xs">
                                        @if($row['last_reminded_at'])
                                            <span class="text-gray-700 font-medium">{{ \Illuminate\Support\Carbon::parse($row['last_reminded_at'])->format('d/m/Y H:i') }}</span>
                                        @else
                                            <span class="text-gray-500">Belum pernah</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 align-top text-right whitespace-nowrap">
                                        @if($email)
                                            <button type="button"
                                                    data-url="{{ route('distribution.pickup-reminder.send', $row['student']) }}"
                                                    data-period="{{ $row['period'] }}"
                                                    data-name="{{ $row['student']->name }}"
                                                    onclick="sendSingleReminder(this)"
                                                    class="inline-flex items-center px-3 py-1.5 border border-primary-500 text-primary-700 hover:bg-primary-50 rounded-lg text-xs font-medium transition">
                                                Kirim
                                            </button>
                                        @else
                                            <button type="button" disabled title="Mahasiswa belum memiliki alamat email"
                                                    class="inline-flex items-center px-3 py-1.5 border border-gray-200 text-gray-400 bg-gray-50 rounded-lg text-xs font-medium cursor-not-allowed">
                                                Kirim
                                            </button>
                                        @endif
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

    @push('scripts')
    <script>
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
