<?php

namespace App\Services\Master;

use App\Models\Vendor;

class VendorService
{
    public function store(array $data): Vendor
    {
        $vendor = Vendor::create($data);

        return $vendor;
    }

    public function update(Vendor $vendor, array $data): Vendor
    {
        $vendor->update($data);

        return $vendor;
    }

    public function destroy(Vendor $vendor): void
    {
        if ($vendor->stockReceives()->exists()) {
            throw new \RuntimeException(
                "Vendor \"{$vendor->name}\" tidak dapat dihapus karena memiliki riwayat penerimaan stok (Stock Receive)."
            );
        }

        $vendor->delete();
    }
}
