<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('category')->nullable()->after('isbn');
            $table->string('publisher')->nullable()->after('category');
            $table->year('year_published')->nullable()->after('publisher');
            $table->text('description')->nullable()->after('year_published');
            $table->integer('available_copies')->default(0)->after('quantity');
            $table->softDeletes();

            $table->index('category');
            $table->index('available_copies');
        });

        // Sync available_copies = quantity for existing books
        \Illuminate\Support\Facades\DB::statement(
            'UPDATE books SET available_copies = quantity WHERE deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['category', 'publisher', 'year_published', 'description', 'available_copies']);
        });
    }
};
