<?php

namespace App\Services;

use App\Models\PurchaseRequest;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PurchaseDossierNumberService
{
    public function assign(PurchaseRequest $purchaseRequest): ?string
    {
        if ($purchaseRequest->type !== 'EXTERNAL') {
            return null;
        }

        if ($purchaseRequest->dossier_number) {
            return $purchaseRequest->dossier_number;
        }

        return DB::transaction(function () use ($purchaseRequest) {

            $year = (int) now()->format('y');

            DB::table('purchase_dossier_sequences')->insertOrIgnore([
                'year' => $year,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('purchase_dossier_sequences')
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            $nextNumber = $sequence->last_number + 1;

            DB::table('purchase_dossier_sequences')
                ->where('year', $year)
                ->update([
                    'last_number' => $nextNumber,
                    'updated_at' => now(),
                ]);

            $dossierNumber = sprintf(
                '%02d/%04d',
                $year,
                $nextNumber
            );

            $purchaseRequest->dossier_number = $dossierNumber;
            $purchaseRequest->save();

            return $dossierNumber;
        });
    }
}