<?php

namespace App\Services\Master;

use App\Models\ItemDepartment;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class ItemDepartmentService
{
    public function store(array $data): ItemDepartment
    {
        // Auto generate sequential numeric code: 01, 02, etc.
        $code = null;
        for ($i = 1; $i <= 99; $i++) {
            $candidate = str_pad($i, 2, '0', STR_PAD_LEFT);
            if (! ItemDepartment::where('code', $candidate)->exists()) {
                $code = $candidate;
                break;
            }
        }

        if (! $code) {
            throw ValidationException::withMessages([
                'label' => 'Semua kode departemen (01-99) sudah terpakai. Harap hubungi admin.',
            ]);
        }

        if (ItemDepartment::where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'label' => "Kode departemen '{$code}' sudah terpakai. Silakan coba lagi.",
            ]);
        }

        $data['code'] = $code;

        try {
            $department = ItemDepartment::create($data);
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw ValidationException::withMessages([
                    'label' => "Kode departemen '{$code}' sudah terpakai. Silakan coba lagi.",
                ]);
            }
            throw $e;
        }

        return $department;
    }

    public function update(ItemDepartment $itemDepartment, array $data): ItemDepartment
    {
        unset($data['code']); // Protect code from modification

        $itemDepartment->update($data);

        return $itemDepartment;
    }

    public function destroy(ItemDepartment $itemDepartment): void
    {
        if ($itemDepartment->items()->exists()) {
            throw new \RuntimeException('Departemen barang tidak dapat dihapus karena masih digunakan pada master barang.');
        }

        $itemDepartment->delete();
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $msg = strtolower($e->getMessage());

        return in_array($sqlState, ['23000', '23505'], true)
            || str_contains($msg, 'duplicate entry')
            || str_contains($msg, 'unique constraint');
    }
}
