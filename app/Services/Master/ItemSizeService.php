<?php

namespace App\Services\Master;

use App\Models\ItemSize;
use App\Models\ItemVariant;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class ItemSizeService
{
    public function store(array $data): ItemSize
    {
        $categoryIds = $data['categories'] ?? [];
        unset($data['categories']);

        $label = trim($data['label']);
        $existingCodes = ItemSize::pluck('code')->flip();

        if (is_numeric($label)) {
            $code = str_pad($label, 2, '0', STR_PAD_LEFT);
        } else {
            $code = null;
            for ($i = 1; $i <= 99; $i++) {
                $candidate = str_pad($i, 2, '0', STR_PAD_LEFT);
                if (! $existingCodes->has($candidate)) {
                    $code = $candidate;
                    break;
                }
            }
            if (! $code) {
                $code = substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $label) ?? ''), 0, 3);
            }
        }

        if ($existingCodes->has($code)) {
            throw ValidationException::withMessages([
                'label' => "Kode ukuran '{$code}' untuk label '{$label}' sudah terpakai. Harap gunakan label lain.",
            ]);
        }

        $data['code'] = $code;

        try {
            $size = ItemSize::create($data);
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw ValidationException::withMessages([
                    'label' => "Kode ukuran '{$code}' sudah terpakai. Silakan coba lagi.",
                ]);
            }
            throw $e;
        }
        $size->categories()->sync($categoryIds);

        return $size;
    }

    public function update(ItemSize $itemSize, array $data): ItemSize
    {
        $categoryIds = $data['categories'] ?? [];
        unset($data['categories']);
        unset($data['code']); // Protect code from modification

        $itemSize->update($data);
        $itemSize->categories()->sync($categoryIds);

        return $itemSize;
    }

    public function destroy(ItemSize $itemSize): void
    {
        if (ItemVariant::where('size_id', $itemSize->id)->exists()) {
            throw new \RuntimeException('Ukuran tidak dapat dihapus karena masih digunakan oleh varian barang.');
        }

        $itemSize->delete();
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $msg = strtolower($e->getMessage());

        return in_array($sqlState, ['23000', '23505'], true)
            || str_contains($msg, 'duplicate entry')
            || str_contains($msg, 'unique constraint');
    }

    public function toggleTag(ItemSize $itemSize, string $field, bool $value): ItemSize
    {
        $itemSize->update([$field => $value]);

        return $itemSize;
    }
}
