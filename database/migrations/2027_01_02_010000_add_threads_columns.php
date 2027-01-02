<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['books', 'articles'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('threads_posted_at')->nullable();
                $table->string('threads_media_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['books', 'articles'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['threads_posted_at', 'threads_media_id']));
        }
    }
};
