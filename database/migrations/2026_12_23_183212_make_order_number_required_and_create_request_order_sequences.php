<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MakeOrderNumberRequiredAndCreateRequestOrderSequences extends Migration
{
    public function up()
    {
        /*
         * =====================================================
         * 1. TABLE DE SÉQUENCE
         * =====================================================
         *
         * Cette table conserve le dernier numéro attribué.
         * La ligne ID = 1 sera verrouillée pendant la génération.
         */

        Schema::create('request_order_sequences', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        /*
         * =====================================================
         * 2. RÉCUPÉRATION DU PLUS GRAND NUMÉRO EXISTANT
         * =====================================================
         */

        $maxNumber = DB::table('request_orders')
            ->whereRaw("order_number REGEXP '^[0-9]+$'")
            ->max(DB::raw('CAST(order_number AS UNSIGNED)'));

        $nextNumber = (int) $maxNumber;

        /*
         * =====================================================
         * 3. ATTRIBUTION DES NUMÉROS AUX ANCIENS BC
         * =====================================================
         *
         * Les BC sans numéro reçoivent une référence unique.
         */

        $ordersWithoutNumber = DB::table('request_orders')
            ->whereNull('order_number')
            ->orWhere('order_number', '')
            ->orderBy('id')
            ->get(['id']);

        foreach ($ordersWithoutNumber as $order) {
            $nextNumber++;

            DB::table('request_orders')
                ->where('id', $order->id)
                ->update([
                    'order_number' => str_pad(
                        (string) $nextNumber,
                        4,
                        '0',
                        STR_PAD_LEFT
                    ),
                ]);
        }

        /*
         * =====================================================
         * 4. INITIALISATION DE LA SÉQUENCE
         * =====================================================
         */

        DB::table('request_order_sequences')->insert([
            'id' => 1,
            'last_number' => $nextNumber,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /*
         * =====================================================
         * 5. RENDRE LE NUMÉRO OBLIGATOIRE
         * =====================================================
         *
         * On conserve l'index UNIQUE existant.
         */

        DB::statement("
            ALTER TABLE request_orders
            MODIFY order_number VARCHAR(100) NOT NULL
        ");
    }

    public function down()
    {
        /*
         * Autoriser à nouveau les valeurs NULL.
         * L'index UNIQUE existant n'est pas supprimé.
         */

        DB::statement("
            ALTER TABLE request_orders
            MODIFY order_number VARCHAR(100) NULL
        ");

        Schema::dropIfExists('request_order_sequences');
    }
}