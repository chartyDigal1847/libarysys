<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            // Expand status to string to support all spec statuses
            $table->string('status')->default('borrowed')->change();
            $table->integer('renewal_count')->default(0)->after('status');
            $table->decimal('penalty_amount', 8, 2)->default(0.00)->after('renewal_count');
            $table->text('notes')->nullable()->after('penalty_amount');
            $table->softDeletes();

            // Only add indexes that don't already exist
            $table->index('status');
            $table->index('due_date');
            // deoris_user_id index already added by migration 000010
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['renewal_count', 'penalty_amount', 'notes']);
        });
    }
};
