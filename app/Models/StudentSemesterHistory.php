<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentSemesterHistory extends Model
{
    protected $fillable = [
        'student_id',
        'student_level',
        'period',
        'study_program_id',
        'generation_id',
        'entitlement_code',
        'promoted_from_level',
        'promoted_at',
        'promoted_by',
    ];

    protected function casts(): array
    {
        return [
            'promoted_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(StudentGeneration::class, 'generation_id');
    }

    public function promotedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'promoted_by');
    }
}
