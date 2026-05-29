<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['visits', 'transactions'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('deoris_user_id')->nullable()->after('id');
                $blueprint->string('user_name')->nullable()->after('deoris_user_id');
                $blueprint->string('user_email')->nullable()->after('user_name');
            });
        }

        if (Schema::hasTable('users')) {
            foreach (['visits', 'transactions'] as $table) {
                $rows = DB::table($table)
                    ->join('users', "{$table}.user_id", '=', 'users.id')
                    ->select("{$table}.id", 'users.id as deoris_user_id', 'users.name', 'users.email')
                    ->get();

                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update([
                        'deoris_user_id' => $row->deoris_user_id,
                        'user_name'      => $row->name,
                        'user_email'     => $row->email,
                    ]);
                }
            }
        }

        Schema::table('visits', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
            $table->unsignedBigInteger('deoris_user_id')->nullable(false)->change();
            $table->index('deoris_user_id');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
            $table->unsignedBigInteger('deoris_user_id')->nullable(false)->change();
            $table->index('deoris_user_id');
        });

        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
            Schema::table('sessions', function (Blueprint $table) {
                $table->dropColumn('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('student');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->dropIndex(['deoris_user_id']);
            $table->dropColumn(['deoris_user_id', 'user_name', 'user_email']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->dropIndex(['deoris_user_id']);
            $table->dropColumn(['deoris_user_id', 'user_name', 'user_email']);
        });
    }
};
