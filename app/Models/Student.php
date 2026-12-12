<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'nim',
        'name',
        'gender',
        'email_kampus',
        'email_pribadi',

        'study_program_id',
        'generation_id',
        'student_level',
        'status',
        'current_semester',
        'entitlement_code',
        'email_verified_at',
    ];

    public function getRouteKeyName(): string
    {
        return 'nim';
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'active' => 'Aktif',
            'leave' => 'Cuti',
            'graduated' => 'Lulus',
            'non_active' => 'Non-Aktif',
            default => ucfirst((string) ($this->status ?? 'active')),
        };
    }

    public function isFreshman(): bool
    {
        return strtolower((string) ($this->studentLevel?->status ?? $this->student_level)) === 'freshman';
    }

    public function resolveNotificationEmail(): ?string
    {
        return $this->email_kampus ?: $this->email_pribadi;
    }

    protected function casts(): array
    {
        return [

            'email_verified_at' => 'datetime',
        ];
    }

    public function getGenderLabelAttribute(): string
    {
        return match ($this->gender) {
            'L' => 'Laki-laki',
            'P' => 'Perempuan',
            'U' => 'Unisex',
            default => '-',
        };
    }

    public function getStudentLevelLabelAttribute(): string
    {
        return $this->studentLevel?->deskripsi ?? $this->student_level ?? '-';
    }

    public function getCurrentSemesterLabelAttribute(): string
    {
        if (! $this->current_semester) {
            return '-';
        }
        $sem = strtoupper(trim((string) $this->current_semester));

        if (preg_match('/^Y(\d+)S(\d+)$/', $sem, $matches)) {
            return 'Year '.$matches[1].' Sem '.$matches[2];
        }

        return $sem === 'GRADUATED' ? 'Graduated' : (string) $this->current_semester;
    }

    public static function generateEntitlementCode(Model $student): ?string
    {
        if (! $student->student_level || ! $student->studyProgram?->faculty) {
            return null;
        }

        return $student->student_level
            .$student->studyProgram->faculty->code
            .$student->studyProgram->code;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(StudentGeneration::class, 'generation_id');
    }

    public function eligibilityRecords(): HasOne
    {
        return $this->hasOne(EligibilityRecord::class)->latestOfMany('id');
    }

    public function eligibilities(): HasMany
    {
        return $this->hasMany(EligibilityRecord::class);
    }

    public function eligibilityForPeriod(?string $period, ?string $studentLevel = null): ?EligibilityRecord
    {
        if (! filled($period)) {
            return $this->eligibilityRecords()->first();
        }

        if ($this->relationLoaded('eligibilities')) {
            if (filled($studentLevel)) {
                return $this->eligibilities->first(
                    fn (EligibilityRecord $record): bool => $record->period === $period && $record->student_level === $studentLevel
                ) ?? $this->eligibilities->first(
                    fn (EligibilityRecord $record): bool => $record->period === $period && $record->student_level === null
                );
            }

            return $this->eligibilities->firstWhere('period', $period);
        }

        if (filled($studentLevel)) {
            return $this->eligibilities()
                ->where('period', $period)
                ->where(fn ($q) => $q->where('student_level', $studentLevel)->orWhereNull('student_level'))
                ->orderByRaw('CASE WHEN student_level = ? THEN 0 ELSE 1 END', [$studentLevel])
                ->first();
        }

        return $this->eligibilities()->where('period', $period)->first();
    }

    public function isEligibleForPeriod(?string $period, ?string $studentLevel = null): bool
    {
        $record = $this->eligibilityForPeriod($period, $studentLevel);

        return (bool) ($record?->is_eligible ?? false);
    }

    public function sizeProfile(): HasOne
    {
        return $this->hasOne(StudentSizeProfile::class);
    }

    public function distributionTransactions(): HasMany
    {
        return $this->hasMany(DistributionTransaction::class);
    }

    public function emailNotifications(): HasMany
    {
        return $this->hasMany(EmailNotification::class);
    }

    public function sizeEventSubmissions(): HasMany
    {
        return $this->hasMany(SizeEventSubmission::class);
    }

    public function activeSizeProfile(): HasOne
    {
        return $this->hasOne(StudentSizeProfile::class)->where('is_filled', true)->latest();
    }

    public function studentLevel(): BelongsTo
    {
        return $this->belongsTo(StudentLevel::class, 'student_level', 'kode');
    }

    public function summary(): HasOne
    {
        return $this->hasOne(StudentSummary::class);
    }

    public function semesterHistories(): HasMany
    {
        return $this->hasMany(StudentSemesterHistory::class)->orderBy('id');
    }
}
