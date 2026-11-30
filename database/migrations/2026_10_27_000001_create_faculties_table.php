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
        Schema::create('faculties', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('code', 30)->nullable()->unique(); // singkatan, mis. FEB
            AuditColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faculties');
    }
};
