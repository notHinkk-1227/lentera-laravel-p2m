<?php

declare(strict_types=1);

use App\Support\AuditColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu tabel untuk SEMUA karya (penelitian, PkM, HKI, buku), baik yang diinput admin maupun
 * yang berasal dari ekspor SINTA. Dulu karya terpisah di dua tabel (articles dan works) yang
 * dipertemukan lewat tebakan judul; kini tidak ada lagi dua sumber kebenaran.
 *
 * Pencegah duplikat di level database:
 * - unique (type, year, title_hash) khusus penelitian dan PkM: judul yang sama (dinormalkan) pada tahun yang sama.
 *   HKI dan buku sengaja dikecualikan: beberapa sertifikat HKI atau ISBN berbeda boleh berjudul sama pada tahun
 *   yang sama (ada empat pasangan seperti itu di data asli); identitasnya adalah nomor HKI/ISBN (external_key).
 * - unique doi dan unique external_key bila terisi.
 * - unique (work_id, position) pada penulis, dan paling banyak satu penulis korespondensi per karya.
 * - unique (work_id, keyword) pada kata kunci.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('works', function (Blueprint $table): void {
            $table->id();
            $table->enum('type', ['RESEARCH', 'PKM', 'HKI', 'BUKU'])->default('RESEARCH');
            $table->string('title', 500);
            $table->char('title_hash', 40); // sha1 dari judul yang dinormalkan, untuk deteksi duplikat
            $table->text('abstract')->nullable();
            // Daftar penulis menurut sumber (teks asli), untuk karya yang penulisnya sebagian besar bukan dosen
            // terdata (buku, HKI). Penulis yang dikenal tetap ditautkan lewat work_authors.
            $table->text('authors_text')->nullable();
            $table->unsignedSmallInteger('year');
            $table->enum('status', ['PUBLISHED'])->default('PUBLISHED'); // dipertahankan agar draf bisa ditambah nanti
            $table->dateTime('published_at')->nullable();

            // Prodi mewakili fakultas (fakultas diturunkan dari prodi, tidak disimpan ganda).
            // Wajib untuk input admin; kosong untuk karya SINTA yang tidak membawa prodi.
            $table->foreignId('study_program_id')->nullable()->constrained('study_programs');

            // Sumber terbit dan tautan eksternal. LENTERA tidak menyimpan PDF, hanya tautan ke sumber.
            $table->string('venue', 255)->nullable();
            $table->string('venue_classification', 120)->nullable();
            $table->string('doi', 190)->nullable();
            $table->string('download_url', 2000)->nullable();
            $table->string('scopus_url', 2000)->nullable();
            $table->string('scholar_url', 2000)->nullable();
            $table->string('sinta_url', 2000)->nullable();
            $table->string('cover_url', 500)->nullable();
            $table->unsignedInteger('download_count')->default(0); // berapa kali tombol "Buka karya" ditekan

            // Roadmap dan khusus PkM
            $table->foreignId('roadmap_topic_id')->nullable()->constrained('roadmap_topics');
            $table->enum('region', ['LOKAL', 'REGIONAL', 'NASIONAL', 'INTERNASIONAL'])->nullable();
            $table->string('partner', 255)->nullable();
            $table->foreignId('source_work_id')->nullable()->constrained('works'); // PkM sebagai tindak lanjut riset
            $table->text('roadmap_note')->nullable();                              // roadmap bertulis dari SINTA
            $table->unsignedSmallInteger('relevance_score')->nullable();           // 0-100
            $table->string('relevance_category', 100)->nullable();

            // Keterangan bebas dari SINTA: PkM = skema dan mitra, riset = program, HKI = status, buku = penerbit.
            $table->text('detail')->nullable();

            // Asal data. external_key menjadikan impor ulang idempoten (tidak menggandakan).
            $table->enum('source', ['MANUAL', 'EXCEL', 'SINTA'])->default('MANUAL');
            $table->string('external_key', 191)->nullable();

            AuditColumns::add($table);

            $table->index(['type', 'year', 'title_hash'], 'works_type_year_title_index');
            $table->index(['type', 'status']);
            $table->index(['status', 'published_at']);
            $table->index(['status', 'download_count']);
            $table->index('year');
            $table->index('study_program_id');
            $table->index('roadmap_topic_id');
            $table->index('source_work_id');
        });
        DB::statement("CREATE UNIQUE INDEX works_type_year_title_unique ON works (type, year, title_hash) WHERE type IN ('RESEARCH', 'PKM')");
        $this->uniqueWhereNotNull('works', 'doi');
        $this->uniqueWhereNotNull('works', 'external_key');

        Schema::create('work_authors', function (Blueprint $table): void {
            $table->foreignId('work_id')->constrained('works')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('authors');
            $table->unsignedSmallInteger('position'); // mulai dari 1
            $table->boolean('corresponding')->default(false);
            AuditColumns::add($table);

            $table->primary(['work_id', 'author_id']);
            $table->unique(['work_id', 'position'], 'work_authors_work_position_unique');
            $table->index('author_id');
        });
        $true = DB::getDriverName() === 'pgsql' ? 'corresponding' : 'corresponding = 1';
        DB::statement("CREATE UNIQUE INDEX work_authors_one_corresponding ON work_authors (work_id) WHERE {$true}");

        Schema::create('work_keywords', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_id')->constrained('works')->cascadeOnDelete();
            $table->string('keyword', 100);
            AuditColumns::add($table);

            $table->unique(['work_id', 'keyword'], 'work_keywords_work_keyword_unique');
            $table->index('keyword');
        });

        Schema::create('work_sdgs', function (Blueprint $table): void {
            $table->foreignId('work_id')->constrained('works')->cascadeOnDelete();
            $table->unsignedTinyInteger('sdg_number');
            AuditColumns::add($table);

            $table->foreign('sdg_number')->references('number')->on('sdgs');
            $table->primary(['work_id', 'sdg_number']);
            $table->index('sdg_number');
        });

        Schema::create('work_research_theme', function (Blueprint $table): void {
            $table->foreignId('work_id')->constrained('works')->cascadeOnDelete();
            $table->foreignId('research_theme_id')->constrained('research_themes');
            AuditColumns::add($table);

            $table->primary(['work_id', 'research_theme_id']);
            $table->index('research_theme_id');
        });

        Schema::create('work_pkm_focus_area', function (Blueprint $table): void {
            $table->foreignId('work_id')->constrained('works')->cascadeOnDelete();
            $table->foreignId('pkm_focus_area_id')->constrained('pkm_focus_areas');
            AuditColumns::add($table);

            $table->primary(['work_id', 'pkm_focus_area_id']);
            $table->index('pkm_focus_area_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_pkm_focus_area');
        Schema::dropIfExists('work_research_theme');
        Schema::dropIfExists('work_sdgs');
        Schema::dropIfExists('work_keywords');
        Schema::dropIfExists('work_authors');
        Schema::dropIfExists('works');
    }

    /** Unik bila terisi, banyak NULL diperbolehkan. */
    private function uniqueWhereNotNull(string $table, string $column): void
    {
        $name = "{$table}_{$column}_unique";

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("CREATE UNIQUE INDEX {$name} ON {$table} ({$column})");

            return;
        }

        DB::statement("CREATE UNIQUE INDEX {$name} ON {$table} ({$column}) WHERE {$column} IS NOT NULL");
    }
};
