<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carousels', function (Blueprint $table) {
            $table->id();
            $table->string('pillar', 20);
            $table->string('topic')->nullable();
            $table->unsignedTinyInteger('slide_count')->default(7);
            $table->string('style', 30);
            $table->string('palette', 30);
            $table->unsignedInteger('seed');
            $table->json('slides')->nullable();
            $table->json('images')->nullable();
            $table->text('caption')->nullable();
            $table->json('platforms');
            $table->boolean('review')->default(false);
            $table->string('status', 20)->default('waiting');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->json('results')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carousels');
    }
};
