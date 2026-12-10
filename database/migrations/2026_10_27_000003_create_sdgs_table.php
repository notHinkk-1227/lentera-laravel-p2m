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
        // 17 SDG. `number` (1..17) menjadi primary key, tanpa auto-increment.
        Schema::create('sdgs', function (Blueprint $table): void {
            $table->unsignedTinyInteger('number')->primary();
            $table->string('name', 150);
            $table->string('short_name', 60);
            AuditColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sdgs');
    }
};
