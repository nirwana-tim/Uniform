@forelse($students as $student)
    @php
        $activePeriod = filled($period ?? null) ? $period : null;
        $activeLevel = filled($studentLevel ?? null) ? $studentLevel : null;
        $periodRecords = $activePeriod
            ? $student->eligibilities->where('period', $activePeriod)->values()
            : $student->eligibilities->values();

        if ($activeLevel) {
            $record = $periodRecords->firstWhere('student_level', $activeLevel)
                ?? $periodRecords->first(fn ($r) => $r->student_level === null);
            $recordLevel = $activeLevel;
        } else {
            $record = $activePeriod
                ? ($periodRecords->first() ?? null)
                : $student->eligibilityRecords;
            $recordLevel = $record?->student_level
                ?? ($activePeriod ? $student->semesterHistories->firstWhere('period', $activePeriod)?->student_level : null)
                ?? $student->student_level;
        }

        $otherPeriodRecords = $activeLevel
            ? collect()
            : $periodRecords->filter(fn ($r) => $record && $r->id !== $record->id)->values();

        $isEligible = $record && $record->is_eligible;
        $paymentStatus = $record ? $record->payment_status : 'Unpaid';
    @endphp
    <tr class="hover:bg-gray-50">
        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $loop->iteration + ($students->currentPage() - 1) * $students->perPage() }}</td>
        <td class="px-6 py-4 whitespace-nowrap text-sm font-mono text-gray-900">{{ $student->nim }}</td>
        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 font-semibold">{{ $student->name }}</td>
        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
            {{ $student->studyProgram?->name ?? '-' }} ({{ $student->studyProgram?->faculty?->code ?? '-' }})
        </td>
        <td class="px-6 py-4 whitespace-nowrap text-sm">
            <div class="flex flex-wrap items-center gap-1.5">
                <x-badge type="primary">{{ $activePeriod ?: ($record?->period ?: '-') }}</x-badge>
                @if(filled($recordLevel))
                    <x-badge type="info">{{ $recordLevel }}</x-badge>
                @endif
                @foreach($otherPeriodRecords as $otherRec)
                    @if(filled($otherRec->student_level))
                        <x-badge :type="$otherRec->is_eligible ? 'success' : 'neutral'">
                            {{ $otherRec->student_level }}: {{ $otherRec->is_eligible ? 'Paid' : 'Unpaid' }}
                        </x-badge>
                    @endif
                @endforeach
            </div>
        </td>
        <td class="px-6 py-4 whitespace-nowrap text-sm">
            @if($isEligible)
                <x-badge type="success">Eligible</x-badge>
            @else
                <x-badge type="neutral">Not Eligible</x-badge>
            @endif
        </td>
        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
            <x-badge type="{{ in_array(strtolower($paymentStatus), ['paid', 'lunas'], true) ? 'success' : 'warning' }}">
                {{ $paymentStatus }}
            </x-badge>
        </td>
        <td class="px-6 py-4 whitespace-nowrap text-sm text-right space-x-1.5">
            <form action="{{ route('finance.eligibility.toggle', $student) }}" method="POST" class="inline-block">
                @csrf
                @if($activePeriod)
                    <input type="hidden" name="period" value="{{ $activePeriod }}">
                @endif
                @if(filled($recordLevel))
                    <input type="hidden" name="student_level" value="{{ $recordLevel }}">
                @endif
                @if($isEligible)
                    <button type="submit" class="inline-flex items-center px-2.5 py-1 border border-red-300 text-red-700 hover:bg-red-50 rounded-md text-xs font-semibold uppercase tracking-widest transition">
                        Set Unpaid
                    </button>
                @else
                    <button type="submit" class="inline-flex items-center px-2.5 py-1 bg-green-600 hover:bg-green-700 text-white rounded-md text-xs font-semibold uppercase tracking-widest transition">
                        Set Paid (Eligible)
                    </button>
                @endif
            </form>
        </td>
    </tr>
@empty
    <tr class="hover:bg-gray-50">
        <td colspan="8" class="px-6 py-4 text-center text-sm text-gray-500">No student data found.</td>
    </tr>
@endforelse
