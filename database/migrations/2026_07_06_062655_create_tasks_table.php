<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            // Нормализованная (lowercase) копия title для регистронезависимого поиска,
            // работающего в т.ч. с кириллицей на любой СУБД (SQLite LOWER/LIKE — ASCII-only).
            $table->string('title_normalized', 255)->nullable();
            $table->text('description')->nullable();
            $table->dateTime('due_date')->nullable();
            $table->string('status')->default(\App\Enums\TaskStatus::Pending->value);
            $table->string('priority')->default(\App\Enums\TaskPriority::Medium->value);
            $table->string('category', 100)->nullable();
            $table->timestamps();

            $table->index('title_normalized');
            $table->index('due_date');
            $table->index(['status', 'priority']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
