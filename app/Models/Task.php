<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'description',
        'due_date',
        'status',
        'priority',
        'category',
    ];

    protected $casts = [
        'due_date' => 'datetime',
        'status'   => TaskStatus::class,
        'priority' => TaskPriority::class,
    ];

    protected static function booted(): void
    {
        // Держим нормализованную копию названия в актуальном состоянии для поиска
        static::saving(function (Task $task): void {
            $task->title_normalized = mb_strtolower((string) $task->title);
        });
    }
}
