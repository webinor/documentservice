<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class AddDossierNumberToPurchaseRequestsTable extends Migration
{
    public function up()
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->string('case_number', 7)
                ->nullable()
                ->after('type');
        });

        // Initialisation des numéros des achats externes existants.
        $counters = [];

        DB::table('purchase_requests')
            ->where('type', 'EXTERNAL')
            ->orderBy('created_at')
            ->orderBy('id')
            ->chunkById(100, function ($requests) use (&$counters) {
                foreach ($requests as $request) {
                    $year = $request->created_at
                        ? date('y', strtotime($request->created_at))
                        : date('y');

                    if (!isset($counters[$year])) {
                        $counters[$year] = 0;
                    }

                    $counters[$year]++;

                    $number = $year . '/' .
                        str_pad($counters[$year], 4, '0', STR_PAD_LEFT);

                    DB::table('purchase_requests')
                        ->where('id', $request->id)
                        ->update([
                            'case_number' => $number,
                        ]);
                }
            });
    }

    public function down()
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            $table->dropColumn('case_number');
        });
    }
}