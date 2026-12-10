@forelse($students as $student)
    <tr class="hover:bg-gray-50">
        <td class="px-3 py-4 whitespace-nowrap">
            <input type="checkbox" name="student_ids[]" value="{{ $student->id }}" class="student-checkbox rounded border-gray-300">
        </td>
        <td class="px-3 py-4 whitespace-nowrap text-sm font-mono text-gray-900">{{ $student->nim }}</td>
        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-700">{{ $student->name }}</td>
        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-500">{{ $student->studyProgram?->name ?? '-' }}</td>
        <td class="px-3 py-4 whitespace-nowrap text-sm text-gray-500">{{ $student->generation?->label ?? '-' }}</td>
        <td class="px-3 py-4 whitespace-nowrap">
            <x-badge type="info">{{ $student->student_level_label }}</x-badge>
        </td>
        <td class="px-3 py-4 whitespace-nowrap">
            @php $latestElig = $student->eligibilityRecords; @endphp
            @if($latestElig && $latestElig->is_eligible)
                <x-badge type="success">Eligible ({{ $latestElig->period }})</x-badge>
            @elseif($latestElig)
                <x-badge type="danger">Not Eligible ({{ $latestElig->period }})</x-badge>
            @else
                <x-badge type="neutral">Belum Diatur</x-badge>
            @endif
        </td>
    </tr>
@empty
    <tr>
        <td colspan="7" class="px-3 py-8 text-center text-sm text-gray-500">
            Tidak ada mahasiswa ditemukan.
        </td>
    </tr>
@endforelse
