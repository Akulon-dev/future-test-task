<?php

namespace Tests\Unit;

use App\DTOs\CreateTaskData;
use App\DTOs\TaskFilters;
use App\DTOs\UpdateTaskData;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Exceptions\StaleTaskException;
use App\Exceptions\TaskNotFoundException;
use App\Models\Task;
use App\Repositories\Contracts\TaskRepositoryInterface;
use App\Services\TaskService;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

class TaskServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function makeTask(array $attrs = []): Task
    {
        return Task::factory()->make(array_merge(['id' => 1, 'title' => 'Test task'], $attrs));
    }

    private function makeService(TaskRepositoryInterface $repo): TaskService
    {
        return new TaskService($repo);
    }

    private function createData(): CreateTaskData
    {
        return new CreateTaskData('Новая задача', null, null, TaskStatus::Pending, TaskPriority::Medium, null);
    }

    private function updateData(array $attrs): UpdateTaskData
    {
        // UpdateTaskData::__construct приватный — используем рефлексию, чтобы не гонять валидацию Request
        $ref = new ReflectionClass(UpdateTaskData::class);
        /** @var UpdateTaskData $dto */
        $dto = $ref->newInstanceWithoutConstructor();
        $prop = $ref->getProperty('attributes');
        $prop->setValue($dto, $attrs);

        return $dto;
    }

    // -----------------------------------------------------------------------
    // getList — кэширование
    // -----------------------------------------------------------------------

    #[Test]
    public function get_list_returns_paginator(): void
    {
        $paginator = new LengthAwarePaginator([], 0, 10);
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->expects($this->once())->method('paginate')->willReturn($paginator);

        $result = $this->makeService($repo)->getList(new TaskFilters());

        // Сервис пересобирает paginator из сериализуемого payload (не тот же объект)
        $this->assertInstanceOf(LengthAwarePaginator::class, $result);
        $this->assertSame(0, $result->total());
    }

    #[Test]
    public function get_list_uses_cache_on_second_call(): void
    {
        $paginator = new LengthAwarePaginator([], 0, 10);
        $repo = $this->createMock(TaskRepositoryInterface::class);

        // Repository должен вызваться ОДИН раз — второй раз из кэша
        $repo->expects($this->once())->method('paginate')->willReturn($paginator);

        $service = $this->makeService($repo);
        $service->getList(new TaskFilters());
        $service->getList(new TaskFilters());
    }

    #[Test]
    public function get_list_bypasses_cache_after_create(): void
    {
        $paginator = new LengthAwarePaginator([], 0, 10);
        $repo = $this->createMock(TaskRepositoryInterface::class);

        // После создания версия кэша меняется → повторный запрос идёт в репозиторий
        $repo->expects($this->exactly(2))->method('paginate')->willReturn($paginator);
        $repo->expects($this->once())->method('create')->willReturn($this->makeTask());

        $service = $this->makeService($repo);

        $service->getList(new TaskFilters());       // miss → DB
        $service->create($this->createData());       // версия ++
        $service->getList(new TaskFilters());       // miss (версия изменилась) → DB
    }

    // -----------------------------------------------------------------------
    // getById — кэширование
    // -----------------------------------------------------------------------

    #[Test]
    public function get_by_id_returns_task(): void
    {
        $task = $this->makeTask(['id' => 42, 'title' => 'Из репозитория']);
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->expects($this->once())->method('findOrFail')->with(42)->willReturn($task);

        // Сервис возвращает регидратированную модель (эквивалентную, но не тот же объект)
        $result = $this->makeService($repo)->getById(42);
        $this->assertInstanceOf(Task::class, $result);
        $this->assertSame(42, $result->id);
        $this->assertSame('Из репозитория', $result->title);
    }

    #[Test]
    public function get_by_id_uses_cache(): void
    {
        $task = $this->makeTask(['id' => 42]);
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->expects($this->once())->method('findOrFail')->willReturn($task);

        $service = $this->makeService($repo);
        $service->getById(42);
        $service->getById(42); // из кэша
    }

    #[Test]
    public function get_by_id_throws_task_not_found(): void
    {
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->method('findOrFail')->willThrowException(new ModelNotFoundException());

        $this->expectException(TaskNotFoundException::class);
        $this->makeService($repo)->getById(999);
    }

    // -----------------------------------------------------------------------
    // create
    // -----------------------------------------------------------------------

    #[Test]
    public function create_returns_task(): void
    {
        $task = $this->makeTask(['title' => 'Создана']);
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->method('create')->willReturn($task);

        $result = $this->makeService($repo)->create(
            new CreateTaskData('Создана', 'описание', new DateTimeImmutable(), TaskStatus::Pending, TaskPriority::High, 'Работа')
        );

        $this->assertSame($task, $result);
    }

    // -----------------------------------------------------------------------
    // update — инвалидация item-кэша, оптимистичная блокировка
    // -----------------------------------------------------------------------

    #[Test]
    public function update_clears_item_cache(): void
    {
        $task = $this->makeTask(['id' => 7]);
        $repo = $this->createMock(TaskRepositoryInterface::class);
        // 1. getById(7) — miss
        // 2. update(7) — findOrFail внутри сервиса
        // 3. getById(7) — miss снова после сброса кэша
        $repo->expects($this->exactly(3))->method('findOrFail')->willReturn($task);
        $repo->method('update')->willReturn($task);

        $service = $this->makeService($repo);
        $service->getById(7);
        $service->update(7, $this->updateData(['title' => 'Обновлено']));
        $service->getById(7);
    }

    #[Test]
    public function update_throws_when_task_not_found(): void
    {
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->method('findOrFail')->willThrowException(new ModelNotFoundException());

        $this->expectException(TaskNotFoundException::class);
        $this->makeService($repo)->update(999, $this->updateData(['title' => 'x']));
    }

    #[Test]
    public function update_throws_conflict_when_task_modified_after_client_snapshot(): void
    {
        $task = $this->makeTask(['id' => 5]);
        $task->updated_at = now(); // задача изменена «сейчас»
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->method('findOrFail')->willReturn($task);

        $this->expectException(StaleTaskException::class);

        // клиент видел версию минутой ранее → конфликт
        $this->makeService($repo)->update(
            5,
            $this->updateData(['title' => 'x']),
            now()->subMinute()->toIso8601String(),
        );
    }

    #[Test]
    public function update_succeeds_when_snapshot_is_current(): void
    {
        $task = $this->makeTask(['id' => 5]);
        $task->updated_at = now();
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->method('findOrFail')->willReturn($task);
        $repo->expects($this->once())->method('update')->willReturn($task);

        $result = $this->makeService($repo)->update(
            5,
            $this->updateData(['title' => 'x']),
            $task->updated_at->toIso8601String(),
        );

        $this->assertSame($task, $result);
    }

    // -----------------------------------------------------------------------
    // delete
    // -----------------------------------------------------------------------

    #[Test]
    public function delete_calls_repository(): void
    {
        $task = $this->makeTask(['id' => 3]);
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->method('findOrFail')->willReturn($task);
        $repo->expects($this->once())->method('delete')->with($task);

        $this->makeService($repo)->delete(3);
    }

    #[Test]
    public function delete_throws_when_task_not_found(): void
    {
        $repo = $this->createMock(TaskRepositoryInterface::class);
        $repo->method('findOrFail')->willThrowException(new ModelNotFoundException());

        $this->expectException(TaskNotFoundException::class);
        $this->makeService($repo)->delete(999);
    }
}
