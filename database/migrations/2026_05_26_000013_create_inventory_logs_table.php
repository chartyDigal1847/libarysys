<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('books')->onDelete('cascade');
            $table->unsignedBigInteger('deoris_user_id')->nullable();
            $table->string('action'); // added, removed, borrowed, returned, adjusted
            $table->integer('quantity_before');
            $table->integer('quantity_after');
            $table->integer('available_before');
            $table->integer('available_after');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index('book_id');
            $table->index('action');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_logs');
    }
};
