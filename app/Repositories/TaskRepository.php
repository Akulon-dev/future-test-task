<?php

namespace App\Repositories;

use App\DTOs\TaskFilters;
use App\Models\Task;
use App\Repositories\Contracts\TaskRepositoryInterface;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class TaskRepository implements TaskRepositoryInterface
{
    public function paginate(TaskFilters $filters): LengthAwarePaginator
    {
        $query = Task::query();

        if (!empty($filters->search)) {
            // Поиск по нормализованной (lowercase) копии названия — регистронезависимо
            // и для кириллицы, на любой СУБД (SQLite LOWER/LIKE — только ASCII).
            $query->where('title_normalized', 'like', '%' . mb_strtolower($filters->search) . '%');
        }

        $query
            ->when($filters->status, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters->priority, fn (Builder $q, $priority) => $q->where('priority', $priority))
            ->when($filters->category, fn (Builder $q, $category) => $q->where('category', $category))
            ->when($filters->dueFrom, fn (Builder $q, $from) => $q->where('due_date', '>=', $from))
            ->when($filters->dueTo, fn (Builder $q, $to) => $q->where('due_date', '<=', $to));

        if ($filters->sort !== null) {
            $query->orderBy($filters->sort, $filters->order);
        }

        return $query->paginate($filters->perPage, page: $filters->page);
    }

    public function findOrFail(int $id): Task
    {
        return Task::findOrFail($id);
    }

    public function create(array $data): Task
    {
        return Task::create($data);
    }

    public function update(Task $task, array $data): Task
    {
        $task->update($data);

        return $task->refresh();
    }

    public function delete(Task $task): void
    {
        $task->delete();
    }
}
