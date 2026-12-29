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
                $table->timestamp('ig_posted_at')->nullable();
                $table->string('ig_media_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['books', 'articles'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['ig_posted_at', 'ig_media_id']));
        }
    }
};
