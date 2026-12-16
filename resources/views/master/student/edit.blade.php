<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Edit Student') }}</h2>
            <a href="{{ route('students.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-300 transition">
                {{ __('Back') }}
            </a>
        </div>
    </x-slot>

    <div>
        <div>
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <form action="{{ route('students.update', $student) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="nim" :value="__('NIM')" :required="true" />
                                <x-text-input id="nim" name="nim" type="text" class="mt-1 block w-full" :value="old('nim', $student->nim)" required />
                                <x-input-error :messages="$errors->get('nim')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="name" :value="__('Full Name')" :required="true" />
                                <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $student->name)" required />
                                <x-input-error :messages="$errors->get('name')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="gender" :value="__('Gender')" :required="true" />
                                <select id="gender" name="gender" required class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">-- Pilih Gender --</option>
                                    <option value="L" {{ old('gender', $student->gender) === 'L' ? 'selected' : '' }}>Laki-laki</option>
                                    <option value="P" {{ old('gender', $student->gender) === 'P' ? 'selected' : '' }}>Perempuan</option>
                                </select>
                                <x-input-error :messages="$errors->get('gender')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="email_kampus" :value="__('Campus Email')" />
                                <x-text-input id="email_kampus" name="email_kampus" type="email" class="mt-1 block w-full" :value="old('email_kampus', $student->email_kampus)" />
                                <x-input-error :messages="$errors->get('email_kampus')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="email_pribadi" :value="__('Personal Email')" />
                                <x-text-input id="email_pribadi" name="email_pribadi" type="email" class="mt-1 block w-full" :value="old('email_pribadi', $student->email_pribadi)" />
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
                                        <option value="{{ $p->id }}" {{ old('study_program_id', $student->study_program_id) == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('study_program_id')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="student_level" :value="__('Student Level')" :required="true" />
                                <select id="student_level" name="student_level" required class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    @foreach($studentLevels as $st)
                                        <option value="{{ $st->kode }}" {{ old('student_level', $student->student_level) == $st->kode ? 'selected' : '' }}>{{ $st->deskripsi }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('student_level')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="status" value="Status Kuliah" />
                                <select id="status" name="status" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="active" @selected(old('status', $student->status ?? 'active') === 'active')>Aktif</option>
                                    <option value="leave" @selected(old('status', $student->status) === 'leave')>Cuti</option>
                                    <option value="non_active" @selected(old('status', $student->status) === 'non_active')>Non-Aktif / DO</option>
                                    <option value="graduated" @selected(old('status', $student->status) === 'graduated')>Lulus</option>
                                </select>
                                <p class="mt-1 text-xs text-gray-500">Status Non-Aktif / DO atau Cuti akan menonaktifkan login mahasiswa & menghentikan pengambilan seragam baru sambil mempertahankan riwayat audit.</p>
                                <x-input-error :messages="$errors->get('status')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="is_eligible" value="Status Eligibility" />
                                @php
                                    $currentEligible = $student->eligibilityRecords;
                                    $selectedEligible = old('is_eligible', '');
                                @endphp
                                <select id="is_eligible" name="is_eligible" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="" @selected($selectedEligible === '')>-- Pertahankan (Jangan Ubah Histori) --</option>
                                    <option value="1" @selected($selectedEligible === '1')>Eligible (Lunas / Paid)</option>
                                    <option value="0" @selected($selectedEligible === '0')>Not Eligible (Belum Lunas / Unpaid)</option>
                                </select>
                                @if($currentEligible)
                                    <p class="mt-1 text-xs text-gray-500">
                                        Saat ini: <strong>{{ $currentEligible->is_eligible ? 'Eligible (Paid)' : 'Not Eligible (Unpaid)' }}</strong>
                                        ({{ $currentEligible->period }}{{ $currentEligible->student_level ? ' · '.$currentEligible->student_level : '' }})
                                    </p>
                                @endif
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

                            @if(isset($sizeOptions))
                            <div>
                                <x-input-label for="baju_size" value="Ukuran Baju / Seragam (Opsional)" />
                                <select id="baju_size" name="baju_size" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">{{ empty($sizeOptions['baju']) ? '-' : '-- Pertahankan / Kosongkan --' }}</option>
                                    @foreach($sizeOptions['baju'] ?? [] as $sz)
                                        <option value="{{ $sz }}" @selected(old('baju_size', $student->activeSizeProfile?->baju_size) === $sz)>{{ $sz }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('baju_size')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="sepatu_size" value="Ukuran Sepatu (Opsional)" />
                                <select id="sepatu_size" name="sepatu_size" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500">
                                    <option value="">{{ empty($sizeOptions['sepatu']) ? '-' : '-- Pertahankan / Kosongkan --' }}</option>
                                    @foreach($sizeOptions['sepatu'] ?? [] as $sz)
                                        <option value="{{ $sz }}" @selected(old('sepatu_size', $student->activeSizeProfile?->sepatu_size) === $sz)>{{ $sz }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('sepatu_size')" class="mt-2" />
                            </div>
                            @endif

                            @if($student->user_id)
                            <div>
                                <x-input-label for="password" :value="__('Reset Password (Optional)')" />
                                <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" placeholder="Leave blank to keep current password" />
                                <x-input-error :messages="$errors->get('password')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="password_confirmation" :value="__('Confirm New Password')" />
                                <x-text-input id="password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" placeholder="Re-type new password" />
                                <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
                            </div>
                            @endif
                        </div>

                        <div class="mt-6 flex items-center gap-3">
                            <x-primary-button>{{ __('Save Changes') }}</x-primary-button>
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
