<?php

namespace App\Services\Master;

use App\Models\StudentGeneration;
use App\Services\CacheKeyRegistry;

class StudentGenerationService
{
    public function store(array $data): StudentGeneration
    {
        $generation = StudentGeneration::create($data);
        CacheKeyRegistry::forgetAcademicStructure();

        return $generation;
    }

    public function update(StudentGeneration $generation, array $data): StudentGeneration
    {
        $generation->update($data);
        CacheKeyRegistry::forgetAcademicStructure();

        return $generation;
    }

    public function destroy(StudentGeneration $generation): void
    {
        if ($generation->students()->exists()) {
            throw new \RuntimeException(
                "Generasi \"{$generation->name}\" tidak dapat dihapus karena masih memiliki mahasiswa terdaftar."
            );
        }

        $generation->delete();
        CacheKeyRegistry::forgetAcademicStructure();
    }
}
