<x-app-layout>
    <div>
        <div>
            <div x-data="serverTable('{{ route('students.promote.form') }}')">
                <x-page-header title="Promote Students" />

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-900">
                        <form action="{{ route('students.promote') }}" method="POST" id="promote-form">
                            @csrf

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                                <div>
                                    <x-input-label value="Target Generation (Opsional)" />
                                    <select name="target_generation_id"
                                        class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                        <option value="">-- Otomatis (Naikkan Semester) --</option>
                                        @foreach($generations as $level)
                                            <option value="{{ $level->id }}">{{ $level->label }} ({{ $level->code }})</option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('target_generation_id')" class="mt-1" />
                                </div>
                                <div>
                                    <x-input-label value="Target Program Studi (Opsional)" />
                                    <select name="target_study_program_id"
                                        class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                        <option value="">-- Tetap di Prodi Saat Ini --</option>
                                        @foreach($studyPrograms as $program)
                                            <option value="{{ $program->id }}">{{ $program->faculty?->code ?? '-' }} - {{ $program->name }}</option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('target_study_program_id')" class="mt-1" />
                                </div>
                                <div>
                                    <x-input-label value="Periode SY Baru (Reset Eligibility)" />
                                    <input type="text" name="new_period" list="promote-periods"
                                           value="{{ old('new_period', $defaultPeriod ?? '') }}"
                                           placeholder="Contoh: 2025/2026 Genap"
                                           class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <datalist id="promote-periods">
                                        @foreach($periods ?? [] as $p)
                                            <option value="{{ $p }}">
                                        @endforeach
                                    </datalist>
                                    <p class="mt-1 text-xs text-gray-500">Membuat record Unpaid baru tanpa menghapus riwayat SY lama.</p>
                                    <x-input-error :messages="$errors->get('new_period')" class="mt-1" />
                                </div>
                            </div>

                            <div class="mb-4 flex flex-wrap items-center gap-4">
                                <input type="text"
                                    x-model="search"
                                    @input.debounce.300ms="page=1; fetchData()"
                                    placeholder="Cari berdasarkan nama atau NIM..."
                                    class="w-full sm:w-72 border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                <span class="text-sm text-gray-500" id="selected-count">0 mahasiswa dipilih</span>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">
                                                <input type="checkbox" id="select-all" class="rounded border-gray-300">
                                            </th>
                                            <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">NIM</th>
                                            <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Nama Lengkap</th>
                                            <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Program Studi</th>
                                            <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Generation</th>
                                            <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Student Level</th>
                                            <th class="px-3 py-3 text-left text-xs font-medium text-gray-500 uppercase">Eligibility</th>
                                        </tr>
                                    </thead>
                                    <tbody id="promote-tbody" x-html="tableHtml" class="bg-white divide-y divide-gray-200">
                                        @include('master.student._promote-table')
                                    </tbody>
                                </table>
                            </div>

                            <div x-html="paginationHtml" class="mt-4">
                                @component('components.alpine-pagination', ['paginator' => $students])@endcomponent
                            </div>

                            <div class="mt-6 flex items-center gap-3">
                                <button type="submit"
                                    onclick="return confirm('Promosi semester untuk mahasiswa terpilih (misal: Year 1 Sem 1 → Year 1 Sem 2)?')"
                                    class="inline-flex items-center px-4 py-2 bg-primary-700 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-primary-800 transition">
                                    Promosikan Mahasiswa Terpilih
                                </button>
                                <a href="{{ route('students.index') }}"
                                    class="inline-flex items-center px-4 py-2 border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-50 transition">
                                    Batal
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        (function () {
            const selectAll = document.getElementById('select-all');
            const tbody = document.getElementById('promote-tbody');
            const counter = document.getElementById('selected-count');

            function updateCount() {
                const all = document.querySelectorAll('#promote-tbody .student-checkbox');
                const checked = document.querySelectorAll('#promote-tbody .student-checkbox:checked');
                if (counter) {
                    counter.textContent = `${checked.length} mahasiswa dipilih`;
                }
                if (selectAll) {
                    selectAll.checked = all.length > 0 && checked.length === all.length;
                }
            }

            selectAll?.addEventListener('change', function () {
                document.querySelectorAll('#promote-tbody .student-checkbox').forEach(cb => {
                    cb.checked = this.checked;
                });
                updateCount();
            });

            tbody?.addEventListener('change', function (e) {
                if (e.target.classList.contains('student-checkbox')) {
                    updateCount();
                }
            });

            if (tbody) {
                new MutationObserver(() => {
                    if (selectAll) selectAll.checked = false;
                    updateCount();
                }).observe(tbody, { childList: true });
            }
        })();
    </script>
    @endpush
</x-app-layout>
