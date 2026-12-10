<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $student = $this->route('student');
        $studentId = $student?->id;
        $userId = $student?->user_id;

        return [
            'nim' => ['required', 'string', 'max:20', Rule::unique('students', 'nim')->ignore($studentId)],
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['required', 'string', 'in:L,P'],
            'email_kampus' => [
                'nullable',
                'email',
                'max:255',
                'ends_with:@krw.horizon.ac.id',
                Rule::unique('students', 'email_kampus')->ignore($studentId),
                Rule::unique('users', 'email')->ignore($userId),
                'required_without_all:email_pribadi',
            ],
            'email_pribadi' => ['nullable', 'email', 'max:255', 'required_without_all:email_kampus'],
            'study_program_id' => ['required', 'integer', 'exists:study_programs,id'],
            'generation_id' => ['nullable', 'integer', 'exists:student_generations,id'],
            'student_level' => ['required', 'string', 'exists:student_levels,kode'],
            'status' => ['nullable', 'string', 'in:active,leave,non_active,graduated'],
            'is_eligible' => ['nullable', 'boolean'],
            'eligibility_period' => ['nullable', 'string', 'max:50'],
            'baju_size' => ['nullable', 'string', 'max:50'],
            'sepatu_size' => ['nullable', 'string', 'max:50'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ];
    }
}
