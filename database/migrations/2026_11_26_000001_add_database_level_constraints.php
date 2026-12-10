<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aturan bisnis yang dijaga langsung oleh database:
 *
 * - Topik roadmap harus bertipe sama dengan karya (FK komposit; hanya SQL Server dan PostgreSQL).
 * - region, partner, source_work_id, roadmap_note, dan skor relevansi hanya boleh terisi pada karya PkM.
 * - Karya tidak boleh menjadi riset sumber bagi dirinya sendiri.
 * - Skor relevansi berada di 0 sampai 100.
 * - Topik non-riset tidak punya spesialisasi.
 *
 * SQLite tidak bisa menambah constraint pada tabel yang sudah ada tanpa membangun ulang tabel,
 * jadi migrasi ini tidak melakukan apa pun di SQLite (lingkungan pengembangan dan tes). Di sana
 * aturan yang sama dijaga oleh model Work (hook saving) dan WorkService.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('roadmap_topics', function (Blueprint $table): void {
            $table->unique(['id', 'type'], 'roadmap_topics_id_type_unique');
        });

        if ($this->supportsEnumForeignKey()) {
            DB::statement('ALTER TABLE works ADD CONSTRAINT works_topic_type_foreign FOREIGN KEY (roadmap_topic_id, type) REFERENCES roadmap_topics (id, type)');
        }
        DB::statement("ALTER TABLE works ADD CONSTRAINT works_pkm_only_check CHECK (type = 'PKM' OR (region IS NULL AND partner IS NULL AND source_work_id IS NULL AND roadmap_note IS NULL AND relevance_score IS NULL AND relevance_category IS NULL))");
        DB::statement('ALTER TABLE works ADD CONSTRAINT works_source_not_self_check CHECK (source_work_id IS NULL OR source_work_id <> id)');
        DB::statement('ALTER TABLE works ADD CONSTRAINT works_relevance_score_check CHECK (relevance_score IS NULL OR relevance_score BETWEEN 0 AND 100)');
        DB::statement("ALTER TABLE roadmap_topics ADD CONSTRAINT roadmap_topics_stream_research_only_check CHECK (type = 'RESEARCH' OR research_stream_id IS NULL)");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        $this->dropConstraint('roadmap_topics', 'roadmap_topics_stream_research_only_check', 'check');
        $this->dropConstraint('works', 'works_relevance_score_check', 'check');
        $this->dropConstraint('works', 'works_source_not_self_check', 'check');
        $this->dropConstraint('works', 'works_pkm_only_check', 'check');
        if ($this->supportsEnumForeignKey()) {
            $this->dropConstraint('works', 'works_topic_type_foreign', 'foreign');
        }
        Schema::table('roadmap_topics', function (Blueprint $table): void {
            $table->dropUnique('roadmap_topics_id_type_unique');
        });
    }

    /**
     * FK pada kolom enum dipakai hanya di SQL Server dan PostgreSQL (enum di sana berupa teks biasa
     * dengan CHECK). MySQL punya tipe ENUM asli yang aturan FK-nya lebih ketat, jadi dilewati.
     */
    private function supportsEnumForeignKey(): bool
    {
        return in_array(DB::getDriverName(), ['sqlsrv', 'pgsql'], true);
    }

    private function dropConstraint(string $table, string $name, string $kind): void
    {
        $driver = DB::getDriverName();
        $clause = match (true) {
            $driver === 'mysql' && $kind === 'foreign' => 'DROP FOREIGN KEY',
            $driver === 'mysql' => 'DROP CHECK',
            default => 'DROP CONSTRAINT',
        };

        DB::statement("ALTER TABLE {$table} {$clause} {$name}");
    }
};
