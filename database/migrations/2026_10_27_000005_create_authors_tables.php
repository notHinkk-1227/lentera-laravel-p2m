<?php

declare(strict_types=1);

use App\Support\AuditColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Identitas orang (authors), nama-nama lain orang yang sama (author_aliases), dan data khusus
 * dosen (lecturer_profiles).
 *
 * - authors hanya menyimpan identitas. Ia dosen bila punya baris di lecturer_profiles.
 * - name_key adalah nama tanpa gelar/tanda baca/huruf besar; dipakai untuk mencocokkan nama.
 * - author_aliases memetakan tiap variasi tulisan nama ke tepat SATU orang (alias_key unik),
 *   sehingga impor berikutnya tidak membuat penulis ganda untuk ejaan yang sudah pernah dikenali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authors', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('name_key', 150);
            $table->enum('type', ['DOSEN', 'MAHASISWA', 'EKSTERNAL'])->default('DOSEN');
            $table->string('affiliation', 190)->nullable();
            $table->string('orcid', 30)->nullable();
            AuditColumns::add($table);

            $table->index('name_key');
            $table->index('type');
        });
        $this->uniqueWhereNotNull('authors', 'orcid');

        Schema::create('author_aliases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained('authors')->cascadeOnDelete();
            $table->string('alias', 150);
            $table->string('alias_key', 150)->unique();
            $table->enum('origin', ['MANUAL', 'IMPORT', 'AUTO'])->default('AUTO'); // AUTO = ditebak otomatis, perlu ditinjau
            AuditColumns::add($table);

            $table->index('author_id');
        });

        Schema::create('lecturer_profiles', function (Blueprint $table): void {
            $table->unsignedBigInteger('author_id')->primary();
            $table->string('slug', 190)->unique();
            $table->foreignId('study_program_id')->nullable()->constrained('study_programs');
            $table->string('sinta_id', 20)->nullable();
            $table->string('nidn', 30)->nullable(); // tidak pernah ditampilkan publik
            $table->string('scopus_author_id', 50)->nullable();
            $table->string('scholar_id', 50)->nullable();
            $table->string('title_prefix', 50)->nullable();
            $table->string('title_suffix', 100)->nullable();
            $table->string('academic_rank', 100)->nullable();
            $table->string('education', 30)->nullable();
            $table->string('photo_url', 500)->nullable();
            $table->text('bio')->nullable();
            $table->boolean('is_public')->default(false);
            $table->double('sinta_score_overall')->nullable();
            $table->double('sinta_score_3yr')->nullable();
            $table->unsignedInteger('scopus_docs')->default(0);
            $table->unsignedInteger('scopus_citations')->default(0);
            $table->unsignedInteger('scopus_h_index')->default(0);
            $table->unsignedInteger('gs_docs')->default(0);
            $table->unsignedInteger('gs_citations')->default(0);
            $table->unsignedInteger('gs_h_index')->default(0);
            $table->unsignedInteger('wos_docs')->default(0);
            $table->unsignedInteger('wos_citations')->default(0);
            $table->unsignedInteger('wos_h_index')->default(0);
            $table->unsignedInteger('garuda_docs')->default(0);
            $table->dateTime('metrics_synced_at')->nullable();
            AuditColumns::add($table);

            $table->foreign('author_id')->references('id')->on('authors')->cascadeOnDelete();
            $table->index('study_program_id');
            $table->index(['is_public', 'scopus_h_index']);
        });
        foreach (['sinta_id', 'nidn', 'scopus_author_id'] as $column) {
            $this->uniqueWhereNotNull('lecturer_profiles', $column);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lecturer_profiles');
        Schema::dropIfExists('author_aliases');
        Schema::dropIfExists('authors');
    }

    /** Unik bila terisi, banyak NULL diperbolehkan (filtered index; MySQL sudah begitu secara bawaan). */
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
