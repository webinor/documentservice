<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class MakeMissionAllowanceAmountsNullable extends Migration
{
    public function up()
    {
        DB::statement("
            ALTER TABLE mission_allowances
            MODIFY quantity INT NULL,
            MODIFY unit_amount DECIMAL(15,2) NULL,
            MODIFY total DECIMAL(15,2) NULL
        ");
    }

    public function down()
    {
        DB::statement("
            UPDATE mission_allowances
            SET
                quantity = COALESCE(quantity, 0),
                unit_amount = COALESCE(unit_amount, 0),
                total = COALESCE(total, 0)
        ");

        DB::statement("
            ALTER TABLE mission_allowances
            MODIFY quantity INT NOT NULL,
            MODIFY unit_amount DECIMAL(15,2) NOT NULL,
            MODIFY total DECIMAL(15,2) NOT NULL
        ");
    }
}