<?php

declare(strict_types=1);

use App\Support\AuditColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kunjungan diagregasi per halaman per hari, tanpa IP dan tanpa identitas pengunjung.
        // subject_id merujuk articles.id atau authors.id menurut subject_type, jadi tanpa foreign key;
        // baris yatim dibersihkan oleh model saat karya atau penulis dihapus.
        Schema::create('page_views', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->date('view_date');
            $table->unsignedInteger('views')->default(0);
            AuditColumns::add($table);

            $table->unique(['subject_type', 'subject_id', 'view_date'], 'page_views_subject_day_unique');
            $table->index(['subject_type', 'view_date'], 'page_views_type_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_views');
    }
};
