<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTaxSnapshotsToRequestOrdersTable extends Migration
{
    public function up()
    {
        Schema::table('request_orders', function (Blueprint $table) {
            $table->decimal('excise_duty_rate_snapshot', 8, 4)
                ->default(2.0000);

            $table->decimal('vat_rate_snapshot', 8, 4)
                ->default(19.2500);

            $table->decimal('taxable_amount_snapshot', 18, 2)
                ->nullable();

            $table->decimal('excise_duty_amount_snapshot', 18, 2)
                ->nullable();

            $table->decimal('vat_amount_snapshot', 18, 2)
                ->nullable();

            $table->decimal('total_amount_snapshot', 18, 2)
                ->nullable();

            $table->timestamp('tax_calculated_at')
                ->nullable();
        });
    }

    public function down()
    {
        Schema::table('request_orders', function (Blueprint $table) {
            $table->dropColumn([
                'excise_duty_rate_snapshot',
                'vat_rate_snapshot',
                'taxable_amount_snapshot',
                'excise_duty_amount_snapshot',
                'vat_amount_snapshot',
                'total_amount_snapshot',
                'tax_calculated_at',
            ]);
        });
    }
}