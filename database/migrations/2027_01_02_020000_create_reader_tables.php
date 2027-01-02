<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Data baca aplikasi Reader (/app): posisi, penanda/sorotan, dan menit baca per hari. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reading_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->json('locator');
            $table->decimal('percent', 5, 2)->default(0);
            $table->boolean('finished')->default(false);
            $table->unsignedBigInteger('client_at'); // milidetik; yang terbaru menang
            $table->timestamps();
            $table->unique(['user_id', 'book_id']);
        });

        Schema::create('reading_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid');
            $table->string('kind', 12); // bookmark | highlight
            $table->json('locator');
            $table->text('excerpt')->nullable();
            $table->text('note')->nullable();
            $table->string('color', 12)->nullable();
            $table->boolean('deleted')->default(false); // disimpan supaya perangkat lain ikut menghapus
            $table->unsignedBigInteger('client_at');
            $table->timestamps();
            $table->unique(['user_id', 'uuid']);
        });

        Schema::create('reading_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('device');
            $table->date('day');
            $table->unsignedInteger('seconds')->default(0);
            $table->unique(['user_id', 'device', 'day']);
        });

        // Login aplikasi Android/iPhone: hanya hash token yang disimpan.
        Schema::create('reader_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('device_name', 120)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reader_tokens');
        Schema::dropIfExists('reading_days');
        Schema::dropIfExists('reading_marks');
        Schema::dropIfExists('reading_states');
    }
};
