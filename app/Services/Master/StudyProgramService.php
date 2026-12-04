<?php

namespace App\Services\Master;

use App\Models\StudyProgram;
use App\Services\CacheKeyRegistry;

class StudyProgramService
{
    public function store(array $data): StudyProgram
    {
        $program = StudyProgram::create($data);
        CacheKeyRegistry::forgetAcademicStructure();

        return $program;
    }

    public function update(StudyProgram $program, array $data): StudyProgram
    {
        $program->update($data);
        CacheKeyRegistry::forgetAcademicStructure();

        return $program;
    }

    public function destroy(StudyProgram $program): void
    {
        if ($program->students()->exists()) {
            throw new \RuntimeException(
                "Program studi \"{$program->name}\" tidak dapat dihapus karena masih memiliki mahasiswa terdaftar."
            );
        }

        $program->delete();
        CacheKeyRegistry::forgetAcademicStructure();
    }
}
