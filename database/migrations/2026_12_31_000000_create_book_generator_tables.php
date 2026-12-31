<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('book_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('author_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pen_name_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('book_id')->nullable()->constrained()->nullOnDelete();

            // Pilihan admin
            $table->string('main_category', 20);            // fiction | nonfiction
            $table->string('content_type', 30);
            $table->text('topic');
            $table->string('word_target', 20)->default('micro');
            $table->string('language', 5)->default('id');
            $table->string('title')->nullable();            // kosong = AI yang memilih
            $table->text('dedication')->nullable();
            $table->json('design');
            $table->unsignedInteger('price')->default(49000); // Rupiah
            $table->string('publish_mode', 20)->default('draft'); // draft | publish | schedule
            $table->timestamp('publish_at')->nullable();

            // Status pipeline
            $table->string('status', 20)->default('queued'); // queued | running | review | done | failed | cancelled
            $table->string('step', 40)->nullable();
            $table->string('run_id', 40)->nullable();
            $table->unsignedInteger('run_seq')->default(0);
            $table->text('error')->nullable();

            // Hasil pipeline
            $table->json('research')->nullable();
            $table->json('plan')->nullable();
            $table->json('audit')->nullable();
            $table->json('repair')->nullable();
            $table->json('originality')->nullable();
            $table->json('metadata')->nullable();
            $table->json('images')->nullable();
            $table->json('output')->nullable();
            $table->json('checks')->nullable();
            $table->json('usage')->nullable();
            $table->timestamps();

            $table->index(['status', 'updated_at']);
        });

        Schema::create('book_project_chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_project_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 20)->default('chapter'); // introduction | chapter | conclusion
            $table->string('title');
            $table->json('brief');
            $table->longText('content')->nullable();
            $table->unsignedInteger('word_count')->default(0);
            $table->timestamps();

            $table->unique(['book_project_id', 'position']);
        });

        Schema::create('book_ideas', function (Blueprint $table) {
            $table->id();
            $table->string('content_type', 30)->index();
            $table->string('language', 5);
            $table->string('title', 500);
            $table->text('idea');
            $table->text('audience');
            $table->text('why');            // tren di baliknya
            $table->json('sources');        // [{title, url, date}]
            $table->char('fingerprint', 40)->unique(); // ide yang sama disimpan sekali
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('books', function (Blueprint $table) {
            // Draft berjadwal terbit sendiri (books:publish-scheduled)
            $table->timestamp('scheduled_at')->nullable()->after('approved_by')->index();
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropIndex(['scheduled_at']);
            $table->dropColumn('scheduled_at');
        });
        Schema::dropIfExists('book_ideas');
        Schema::dropIfExists('book_project_chapters');
        Schema::dropIfExists('book_projects');
    }
};
