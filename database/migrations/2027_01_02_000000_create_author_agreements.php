<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('authors', function (Blueprint $table) {
            $table->string('terms_signature', 120)->nullable();
            // Diisi saat admin mengangkat penulis: tanda tangan langsung memverifikasi akunnya
            $table->timestamp('invited_at')->nullable();
        });

        // Bukti persetujuan. Hanya ditambah, tidak pernah diubah; tetap ada walau akun dihapus.
        Schema::create('author_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->nullable()->constrained()->nullOnDelete();
            $table->string('display_name');
            $table->string('email');
            $table->string('signature_name', 120);
            $table->string('terms_version', 20);
            $table->longText('terms_html');
            $table->char('terms_hash', 64);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('signed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('author_agreements');
        Schema::table('authors', fn (Blueprint $table) => $table->dropColumn(['terms_signature', 'invited_at']));
    }
};
