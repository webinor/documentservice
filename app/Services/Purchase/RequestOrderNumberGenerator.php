<?php

namespace App\Services\Purchase;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class RequestOrderNumberGenerator
{
    /**
     * ID unique de la ligne de séquence.
     */
    const SEQUENCE_ID = 1;

    /**
     * Génère le prochain numéro de bon de commande.
     *
     * Format :
     * 0001
     * 0002
     * 0022
     * 0023
     *
     * Le verrouillage pessimiste évite les doublons
     * lors de créations simultanées.
     *
     * @return string
     */
    public function generate()
    {
        return DB::transaction(function () {

            $sequence = DB::table('request_order_sequences')
                ->where('id', self::SEQUENCE_ID)
                ->lockForUpdate()
                ->first();

            if (!$sequence) {
                throw new RuntimeException(
                    'La séquence des bons de commande est introuvable.'
                );
            }

            $nextNumber = ((int) $sequence->last_number) + 1;

            DB::table('request_order_sequences')
                ->where('id', self::SEQUENCE_ID)
                ->update([
                    'last_number' => $nextNumber,
                    'updated_at' => now(),
                ]);

            return str_pad(
                (string) $nextNumber,
                4,
                '0',
                STR_PAD_LEFT
            );
        });
    }
}