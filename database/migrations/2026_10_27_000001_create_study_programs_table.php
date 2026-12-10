<?php

declare(strict_types=1);

use App\Support\AuditColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Program studi (prodi). Satu prodi milik satu fakultas; nama prodi unik di seluruh kampus. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_programs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('faculty_id')->constrained('faculties');
            $table->string('name', 150)->unique();
            AuditColumns::add($table);

            $table->index('faculty_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_programs');
    }
};
