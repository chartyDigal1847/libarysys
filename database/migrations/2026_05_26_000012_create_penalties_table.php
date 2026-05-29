<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penalties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->onDelete('cascade');
            $table->unsignedBigInteger('deoris_user_id');
            $table->string('user_name');
            $table->string('user_email');
            $table->decimal('amount', 8, 2)->default(0.00);
            $table->string('reason')->default('overdue');
            $table->enum('status', ['unpaid', 'paid', 'waived'])->default('unpaid');
            $table->date('issued_date');
            $table->date('paid_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('deoris_user_id');
            $table->index('status');
            $table->index('issued_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penalties');
    }
};
