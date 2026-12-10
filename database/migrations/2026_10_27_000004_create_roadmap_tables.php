<?php

declare(strict_types=1);

use App\Support\AuditColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Taksonomi roadmap Renstra 2024-2028: 4 spesialisasi, 10 tema, 6 bidang fokus PkM, 72 topik.
 * Kode topik ("A", "B") tidak unik lintas spesialisasi, jadi keunikan lewat `slug`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_streams', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150)->unique();
            AuditColumns::add($table);
        });

        Schema::create('research_themes', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 150)->unique();
            AuditColumns::add($table);
        });

        // Pivot eksplisit (di Prisma ini relasi implisit "_ResearchStreamToResearchTheme").
        Schema::create('research_stream_theme', function (Blueprint $table): void {
            $table->foreignId('research_stream_id')->constrained('research_streams')->cascadeOnDelete();
            $table->foreignId('research_theme_id')->constrained('research_themes');
            AuditColumns::add($table);

            $table->primary(['research_stream_id', 'research_theme_id']);
            $table->index('research_theme_id');
        });

        Schema::create('pkm_focus_areas', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 190)->unique();
            AuditColumns::add($table);
        });

        Schema::create('roadmap_years', function (Blueprint $table): void {
            $table->unsignedSmallInteger('year')->primary();
            $table->string('pkm_theme', 255);
            AuditColumns::add($table);
        });

        Schema::create('roadmap_topics', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 150)->unique();
            $table->enum('type', ['RESEARCH', 'PKM']);
            $table->unsignedSmallInteger('year');
            $table->string('code', 10);
            $table->string('title', 255);
            $table->foreignId('research_stream_id')->nullable()->constrained('research_streams');
            AuditColumns::add($table);

            $table->foreign('year')->references('year')->on('roadmap_years');
            $table->index(['type', 'year']);
            $table->index('research_stream_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roadmap_topics');
        Schema::dropIfExists('roadmap_years');
        Schema::dropIfExists('pkm_focus_areas');
        Schema::dropIfExists('research_stream_theme');
        Schema::dropIfExists('research_themes');
        Schema::dropIfExists('research_streams');
    }
};
