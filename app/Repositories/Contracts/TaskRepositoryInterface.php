<?php

namespace App\Repositories\Contracts;

use App\DTOs\TaskFilters;
use App\Models\Task;
use Illuminate\Pagination\LengthAwarePaginator;

interface TaskRepositoryInterface
{
    public function paginate(TaskFilters $filters): LengthAwarePaginator;

    public function findOrFail(int $id): Task;

    public function create(array $data): Task;

    public function update(Task $task, array $data): Task;

    public function delete(Task $task): void;
}
