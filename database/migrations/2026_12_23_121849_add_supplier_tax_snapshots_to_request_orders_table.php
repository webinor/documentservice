<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSupplierTaxSnapshotsToRequestOrdersTable extends Migration
{
    public function up()
{
    Schema::table('request_orders', function (Blueprint $table) {
        $table->string('supplier_tax_regime_snapshot', 30)
            ->nullable()
            ->after('supplier_id');

        $table->string('supplier_vat_number_snapshot', 100)
            ->nullable()
            ->after('supplier_tax_regime_snapshot');
    });
}

public function down()
{
    Schema::table('request_orders', function (Blueprint $table) {
        $table->dropColumn([
            'supplier_tax_regime_snapshot',
            'supplier_vat_number_snapshot',
        ]);
    });
}
}
