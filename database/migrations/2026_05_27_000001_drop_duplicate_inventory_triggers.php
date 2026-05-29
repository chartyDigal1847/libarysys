<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS auto_decrement_available_on_borrow');
        DB::unprepared('DROP TRIGGER IF EXISTS auto_increment_available_on_return');
        DB::unprepared('DROP TRIGGER IF EXISTS log_inventory_on_book_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS log_inventory_on_book_update');
    }

    public function down(): void
    {
        // Intentionally left empty. Stock and inventory logs are owned by
        // Laravel code so the acting DEORIS user and row locks stay accurate.
    }
};
