<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class CacheKeyRegistry
{
    public const SMTP_ACTIVE = 'smtp_setting.active';

    public const STUDENT_COUNT_KEYS = [
        'student-count-total',
        'student-count-with-account',
        'student-count-without-account',
    ];

    public const REPORT_LOOKUP_KEYS = [
        'report-stock-opnames',
        'report-items',
        'report-categories',
        'report-categories-options',
        'report-generations',
        'report-study-programs',
    ];

    public const ACADEMIC_STRUCTURE_KEYS = [
        'faculties-all',
        'study-programs-faculty',
        'report-generations',
        'report-study-programs',
    ];

    public static function forgetSmtpSetting(): void
    {
        Cache::forget(self::SMTP_ACTIVE);
    }

    public static function forgetStudentCounts(): void
    {
        foreach (self::STUDENT_COUNT_KEYS as $key) {
            Cache::forget($key);
        }
    }

    public static function forgetReportLookup(): void
    {
        foreach (self::REPORT_LOOKUP_KEYS as $key) {
            Cache::forget($key);
        }
    }

    public static function forgetAcademicStructure(): void
    {
        foreach (self::ACADEMIC_STRUCTURE_KEYS as $key) {
            Cache::forget($key);
        }
    }
}
