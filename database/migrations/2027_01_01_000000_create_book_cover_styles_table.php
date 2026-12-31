<?php

use App\Models\BookCoverStyle;
use App\Models\BookProject;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_cover_styles', function (Blueprint $table) {
            $table->id();
            // Not a foreign key: a look stays when its project is deleted
            $table->unsignedBigInteger('book_project_id')->nullable()->index();
            $table->string('name');
            $table->string('layout', 30);
            $table->string('font', 30);
            $table->text('medium');
            $table->json('palette');
            $table->timestamps();
        });

        // Covers already made with "Kejutkan saya" join the list too
        foreach (BookProject::orderBy('id')->get() as $project) {
            BookCoverStyle::keep($project);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('book_cover_styles');
    }
};
