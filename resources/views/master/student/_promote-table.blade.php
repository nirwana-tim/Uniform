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
    </tr>
@empty
    <tr>
        <td colspan="6" class="px-3 py-8 text-center text-sm text-gray-500">
            Tidak ada mahasiswa ditemukan.
        </td>
    </tr>
@endforelse
