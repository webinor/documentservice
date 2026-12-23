<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTotalHtToRequestOrderItemsTable extends Migration
{
    public function up()
    {
        Schema::table('request_order_items', function (Blueprint $table) {
            $table->decimal('total_ht', 18, 2)
                ->default(0)
                ->after('unit_price');
        });
    }

    public function down()
    {
        Schema::table('request_order_items', function (Blueprint $table) {
            $table->dropColumn('total_ht');
        });
    }
}