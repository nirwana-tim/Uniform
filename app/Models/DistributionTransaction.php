<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DistributionTransaction extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'student_id',
        'schedule_id',
        'period',
        'entitlement_period',
        'student_level_at_distribution',
        'student_nim_snapshot',
        'student_name_snapshot',
        'study_program_name_snapshot',
        'staff_id',
        'status',
        'is_backlog_claim',
        'pickup_time',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'pickup_time' => 'datetime',
            'is_backlog_claim' => 'boolean',
        ];
    }

    public function getDisplayStudentNimAttribute(): string
    {
        return $this->student_nim_snapshot ?: ($this->student?->nim ?? '-');
    }

    public function getDisplayStudentNameAttribute(): string
    {
        return $this->student_name_snapshot ?: ($this->student?->name ?? '-');
    }

    public function getDisplayStudyProgramAttribute(): string
    {
        return $this->study_program_name_snapshot ?: ($this->student?->studyProgram?->name ?? '-');
    }

    public function getStudentLevelLabelAttribute(): string
    {
        $level = $this->student_level_at_distribution ?: $this->student?->student_level;

        if (! $level) {
            return '-';
        }

        if (preg_match('/^Y(\d+)S(\d+)$/i', $level, $m)) {
            return 'Year '.$m[1].' Sem '.$m[2];
        }

        return $level;
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id')->withTrashed();
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DistributionSchedule::class, 'schedule_id')->withTrashed();
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DistributionItem::class, 'transaction_id');
    }
}
