<?php

namespace App\Services\Master;

use App\Models\Faculty;
use App\Services\CacheKeyRegistry;

class FacultyService
{
    public function store(array $data): Faculty
    {
        $faculty = Faculty::create($data);
        CacheKeyRegistry::forgetAcademicStructure();

        return $faculty;
    }

    public function update(Faculty $faculty, array $data): Faculty
    {
        $faculty->update($data);
        CacheKeyRegistry::forgetAcademicStructure();

        return $faculty;
    }

    public function destroy(Faculty $faculty): void
    {
        if ($faculty->studyPrograms()->exists()) {
            throw new \RuntimeException(
                "Fakultas \"{$faculty->name}\" tidak dapat dihapus karena masih memiliki program studi."
            );
        }

        $faculty->delete();
        CacheKeyRegistry::forgetAcademicStructure();
    }
}
