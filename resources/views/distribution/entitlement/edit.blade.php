<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Edit Entitlement') }}</h2>
            <a href="{{ route('distribution.entitlement.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-300 transition">{{ __('← Back') }}</a>
        </div>
    </x-slot>

    <div>
        <div>
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <form id="entitlement-form" action="{{ route('distribution.entitlement.update', $entitlement) }}" method="POST">
                        @csrf @method('PUT')

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="generation_id" :value="__('Angkatan (Generation)')" />
                                <select id="generation_id" name="generation_id" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">-- Global (Semua Angkatan / Legacy) --</option>
                                    @foreach($generations ?? [] as $gen)
                                        <option value="{{ $gen->id }}" {{ old('generation_id', $entitlement->generation_id) == $gen->id ? 'selected' : '' }}>
                                            {{ $gen->label }} — {{ $gen->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('generation_id')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="prodi_select" :value="__('Study Program')" />
                                <select id="prodi_select" name="prodi_code" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">-- Select Study Program --</option>
                                    @foreach($studyPrograms as $prodi)
                                        <option value="{{ $prodi->code }}" data-faculty="{{ $prodi->faculty?->code ?? '' }}" {{ old('prodi_code') ? (old('prodi_code') === $prodi->code ? 'selected' : '') : ($matchedStudyProgramId == $prodi->id ? 'selected' : '') }}>
                                            {{ $prodi->name }} (Faculty: {{ $prodi->faculty?->code ?? '-' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label :value="__('Entitlement Code')" />
                                <x-text-input id="code_display" type="text" class="mt-1 block w-full bg-gray-50 text-gray-500 font-mono" :value="old('code', $entitlement->code)" disabled />
                                <input type="hidden" name="code" id="code" value="{{ old('code', $entitlement->code) }}">
                            </div>
                            <div>
                                <x-input-label for="student_level" :value="__('Student Level')" />
                                <select id="student_level" name="student_level" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="">-- Select Type --</option>
                                    @foreach($studentLevels as $st)
                                        <option value="{{ $st->kode }}" {{ old('student_level', $entitlement->student_level) == $st->kode ? 'selected' : '' }}>{{ $st->deskripsi }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('student_level')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="is_active" :value="__('Status')" />
                                <select id="is_active" name="is_active" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500 text-sm">
                                    <option value="1" {{ old('is_active', $entitlement->is_active) == '1' ? 'selected' : '' }}>Active</option>
                                    <option value="0" {{ old('is_active', $entitlement->is_active) == '0' ? 'selected' : '' }}>Inactive</option>
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <x-input-label for="description" :value="__('Description')" />
                                <textarea id="description" name="description" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-primary-500 focus:ring-primary-500" rows="2">{{ old('description', $entitlement->description) }}</textarea>
                                <x-input-error :messages="$errors->get('description')" class="mt-2" />
                            </div>

                            {{-- Simplified Grid of Checked Items --}}
                            <div class="md:col-span-2">
                                @include('distribution.entitlement._items-grid', ['items' => $items, 'entitlement' => $entitlement])
                                <x-input-error :messages="$errors->get('items')" class="mt-2" />
                            </div>
                        </div>

                        <div class="mt-6 flex items-center gap-3">
                            <x-primary-button>{{ __('Update') }}</x-primary-button>
                            <a href="{{ route('distribution.entitlement.index') }}" class="inline-flex items-center px-4 py-2 bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-300 transition">{{ __('Cancel') }}</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const studentLevelSelect = document.getElementById('student_level');
        const prodiSelect = document.getElementById('prodi_select');
        const codeInput = document.getElementById('code');
        const codeDisplay = document.getElementById('code_display');
        const form = document.getElementById('entitlement-form');
        if (!form) return;

        function updateCode() {
            const levelCode = studentLevelSelect.value;
            const selectedProdiOpt = prodiSelect.options[prodiSelect.selectedIndex];
            const facultyCode = selectedProdiOpt ? selectedProdiOpt.dataset.faculty : '';
            const prodiCode = prodiSelect.value;

            if (levelCode && facultyCode && prodiCode) {
                const newCode = `${levelCode}${facultyCode}${prodiCode}`;
                codeInput.value = newCode;
                codeDisplay.value = newCode;
            } else {
                codeInput.value = '';
                codeDisplay.value = '';
            }
        }

        studentLevelSelect.addEventListener('change', updateCode);
        prodiSelect.addEventListener('change', updateCode);

        form.addEventListener('submit', function (e) {
            if (!codeInput.value) {
                e.preventDefault();
                alert('Silakan pilih Program Studi dan Student Level untuk menghasilkan kode entitlement.');
            }
        });
    });
</script>
@endpush
</x-app-layout>
