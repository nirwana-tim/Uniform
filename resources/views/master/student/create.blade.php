<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Add Student') }}</h2>
            <a href="{{ route('students.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-300 transition">
                {{ __('Back') }}
            </a>
        </div>
    </x-slot>

    <div>
        <div>
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <form action="{{ route('students.store') }}" method="POST">
                        @csrf

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="nim" :value="__('NIM')" :required="true" />
                                <x-text-input id="nim" name="nim" type="text" class="mt-1 block w-full" :value="old('nim')" required autofocus />
                                <x-input-error :messages="$errors->get('nim')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="name" :value="__('Full Name')" :required="true" />
                                <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name')" required />
                                <x-input-error :messages="$errors->get('name')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="gender" :value="__('Gender')" :required="true" />
                                <select id="gender" name="gender" required class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">-- Pilih Gender --</option>
                                    <option value="L" {{ old('gender') === 'L' ? 'selected' : '' }}>Laki-laki</option>
                                    <option value="P" {{ old('gender') === 'P' ? 'selected' : '' }}>Perempuan</option>
                                </select>
                                <x-input-error :messages="$errors->get('gender')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="email_kampus" :value="__('Campus Email')" />
                                <x-text-input id="email_kampus" name="email_kampus" type="email" class="mt-1 block w-full" :value="old('email_kampus')" placeholder="nim@krw.horizon.ac.id" />
                                <x-input-error :messages="$errors->get('email_kampus')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="email_pribadi" :value="__('Personal Email')" />
                                <x-text-input id="email_pribadi" name="email_pribadi" type="email" class="mt-1 block w-full" :value="old('email_pribadi')" />
                                <x-input-error :messages="$errors->get('email_pribadi')" class="mt-2" />
                            </div>

                            <div class="md:col-span-2">
                                <p class="mt-1 text-sm text-gray-500">
                                    Minimal satu email harus diisi (Kampus atau Pribadi).
                                </p>
                            </div>

                            <div>
                                <x-input-label for="study_program_id" :value="__('Study Program')" :required="true" />
                                <select id="study_program_id" name="study_program_id" required
                                        class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">-- Select Study Program --</option>
                                    @foreach($studyPrograms as $p)
                                        <option value="{{ $p->id }}" {{ old('study_program_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('study_program_id')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="student_level" :value="__('Student Level')" :required="true" />
                                <select id="student_level" name="student_level" required class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    @foreach($studentLevels as $st)
                                        <option value="{{ $st->kode }}" {{ old('student_level') == $st->kode ? 'selected' : '' }}>{{ $st->deskripsi }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('student_level')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="is_eligible" value="Status Eligibility" />
                                <select id="is_eligible" name="is_eligible" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="1" @selected(old('is_eligible', '1') === '1')>Eligible (Lunas / Paid)</option>
                                    <option value="0" @selected(old('is_eligible', '1') === '0')>Not Eligible (Belum Lunas / Unpaid)</option>
                                </select>
                                <x-input-error :messages="$errors->get('is_eligible')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="eligibility_period" value="Periode SY Eligibility" />
                                <input id="eligibility_period" name="eligibility_period" type="text"
                                    list="eligibility-periods-list"
                                    value="{{ old('eligibility_period', $defaultPeriod ?? '') }}"
                                    placeholder="Contoh: 2025/2026 Ganjil"
                                    class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                <datalist id="eligibility-periods-list">
                                    @foreach($eligibilityPeriods ?? [] as $ep)
                                        <option value="{{ $ep }}">
                                    @endforeach
                                </datalist>
                                <x-input-error :messages="$errors->get('eligibility_period')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="baju_size" :value="__('Ukuran Baju (Opsional)')" />
                                <select id="baju_size" name="baju_size" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">{{ empty($sizeOptions['baju']) ? '-' : '-- Pilih Ukuran Baju --' }}</option>
                                    @foreach($sizeOptions['baju'] ?? [] as $sz)
                                        <option value="{{ $sz }}" {{ old('baju_size') == $sz ? 'selected' : '' }}>{{ $sz }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('baju_size')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="sepatu_size" :value="__('Ukuran Sepatu (Opsional)')" />
                                <select id="sepatu_size" name="sepatu_size" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">{{ empty($sizeOptions['sepatu']) ? '-' : '-- Pilih Ukuran Sepatu --' }}</option>
                                    @foreach($sizeOptions['sepatu'] ?? [] as $sz)
                                        <option value="{{ $sz }}" {{ old('sepatu_size') == $sz ? 'selected' : '' }}>{{ $sz }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('sepatu_size')" class="mt-2" />
                            </div>

                            <div class="md:col-span-2">
                                <p class="mt-1 text-sm text-gray-500">
                                    Generasi mahasiswa diisi otomatis berdasarkan tahun pada NIM. Jika Ukuran Baju/Sepatu diisi, profil ukuran langsung aktif tanpa perlu menunggu Event Perubahan Ukuran.
                                </p>
                            </div>
                        </div>

                        <div class="mt-6 flex items-center gap-3">
                            <x-primary-button>{{ __('Save') }}</x-primary-button>
                            <a href="{{ route('students.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-300 transition">
                                {{ __('Cancel') }}
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
