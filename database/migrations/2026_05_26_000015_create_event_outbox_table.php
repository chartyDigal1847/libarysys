<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique();
            $table->string('event_name');
            $table->string('source_service')->default('LibrarySys');
            $table->json('payload');
            $table->string('schema_version')->default('1.0');
            $table->string('correlation_id')->nullable();
            $table->string('nonce')->nullable();
            $table->string('signature')->nullable();
            $table->enum('status', ['pending', 'published', 'failed'])->default('pending');
            $table->integer('attempts')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('event_name');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_outbox');
    }
};
