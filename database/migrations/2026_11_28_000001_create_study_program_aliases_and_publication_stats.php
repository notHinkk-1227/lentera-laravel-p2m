<?php

declare(strict_types=1);

use App\Support\AuditColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - study_program_aliases: penulisan lain nama prodi (mis. "S1 Manajemen", "D3 Multi Media") yang menunjuk
 *   ke prodi data master. Menggantikan daftar pemetaan yang dulu tertanam di kode, sehingga nama baru dari
 *   SINTA cukup ditambahkan sebagai data, tanpa mengubah program.
 * - publication_stats: jumlah publikasi universitas per sumber (Scopus, Google Scholar, WOS), tahun, dan
 *   kategori (kuartil Scopus, akreditasi SINTA, inti WOS). Hanya angka yang ditampilkan, bukan daftar karya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_program_aliases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('study_program_id')->constrained('study_programs')->cascadeOnDelete();
            $table->string('alias', 150);
            $table->string('alias_key', 150)->unique();
            AuditColumns::add($table);

            $table->index('study_program_id');
        });

        Schema::create('publication_stats', function (Blueprint $table): void {
            $table->id();
            $table->enum('source', ['SCOPUS', 'GOOGLE', 'WOS']);
            $table->unsignedSmallInteger('year');
            // ALL = seluruh publikasi pada tahun itu; selain itu kuartil (Q1..Q4), akreditasi (S1..S6),
            // CORE (WOS), atau "-" untuk yang tanpa kategori.
            $table->string('category', 20)->default('ALL');
            $table->unsignedInteger('documents');        // judul unik (Google Scholar memuat baris ganda per penulis)
            $table->unsignedInteger('rows_exported');    // jumlah baris mentah di file ekspor
            $table->unsignedInteger('citations')->default(0);
            $table->date('exported_on')->nullable();
            AuditColumns::add($table);

            $table->unique(['source', 'year', 'category'], 'publication_stats_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_stats');
        Schema::dropIfExists('study_program_aliases');
    }
};
