<?php

namespace App\Services;

use App\DTOs\CreateTaskData;
use App\DTOs\TaskFilters;
use App\DTOs\UpdateTaskData;
use App\Exceptions\StaleTaskException;
use App\Exceptions\TaskNotFoundException;
use App\Models\Task;
use App\Repositories\Contracts\TaskRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TaskService
{
    private const int CACHE_TTL_MINUTES = 5;
    private const string LIST_VERSION_KEY = 'tasks.list.version';

    public function __construct(
        private readonly TaskRepositoryInterface $repository,
    ) {}

    public function getList(TaskFilters $filters): LengthAwarePaginator
    {
        // Кэшируем сериализуемый примитив (сырые атрибуты + мета), а не ORM-объект:
        // paginator/модели ненадёжно переживают serialize в database/redis-стораджах.
        $payload = Cache::remember(
            $this->listCacheKey($filters),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            function () use ($filters) {
                $paginator = $this->repository->paginate($filters);

                return [
                    'items'       => array_map(fn (Task $t) => $t->getAttributes(), $paginator->items()),
                    'total'       => $paginator->total(),
                    'perPage'     => $paginator->perPage(),
                    'currentPage' => $paginator->currentPage(),
                ];
            }
        );

        return new LengthAwarePaginator(
            array_map(fn (array $attrs) => $this->hydrate($attrs), $payload['items']),
            $payload['total'],
            $payload['perPage'],
            $payload['currentPage'],
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'page'],
        );
    }

    public function getById(int $id): Task
    {
        $attrs = Cache::remember(
            $this->itemCacheKey($id),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            function () use ($id) {
                try {
                    return $this->repository->findOrFail($id)->getAttributes();
                } catch (ModelNotFoundException) {
                    throw new TaskNotFoundException($id);
                }
            }
        );

        return $this->hydrate($attrs);
    }

    /**
     * Восстанавливает модель Task из сырых атрибутов (как из БД), помечая её existing.
     *
     * @param array<string, mixed> $attrs
     */
    private function hydrate(array $attrs): Task
    {
        return (new Task())->newFromBuilder($attrs);
    }

    public function create(CreateTaskData $data): Task
    {
        $task = $this->repository->create($data->toArray());

        $this->bustListCache();

        Log::info('Task created', ['id' => $task->id, 'title' => $task->title]);

        return $task;
    }

    /**
     * @param string|null $ifUnmodifiedSince Значение заголовка If-Unmodified-Since —
     *                                        updated_at, который клиент видел последним.
     *                                        При расхождении бросаем 409 (оптимистичная блокировка).
     */
    public function update(int $id, UpdateTaskData $data, ?string $ifUnmodifiedSince = null): Task
    {
        try {
            $task = $this->repository->findOrFail($id);
        } catch (ModelNotFoundException) {
            throw new TaskNotFoundException($id);
        }

        if ($ifUnmodifiedSince !== null
            && $task->updated_at->gt(CarbonImmutable::parse($ifUnmodifiedSince))
        ) {
            throw new StaleTaskException($id);
        }

        $updated = $this->repository->update($task, $data->toArray());

        Cache::forget($this->itemCacheKey($id));
        $this->bustListCache();

        Log::info('Task updated', ['id' => $id]);

        return $updated;
    }

    public function delete(int $id): void
    {
        try {
            $task = $this->repository->findOrFail($id);
        } catch (ModelNotFoundException) {
            throw new TaskNotFoundException($id);
        }

        $this->repository->delete($task);

        Cache::forget($this->itemCacheKey($id));
        $this->bustListCache();

        Log::info('Task deleted', ['id' => $id]);
    }

    private function bustListCache(): void
    {
        // Cache::increment НЕ создаёт отсутствующий ключ в database/file-сторах
        // (возвращает false и ничего не пишет) — тогда версия навсегда осталась бы 0,
        // а список отдавался бы из устаревшего кэша. Инициализируем ключ через add().
        if (! Cache::add(self::LIST_VERSION_KEY, 1)) {
            Cache::increment(self::LIST_VERSION_KEY);
        }
    }

    private function listCacheKey(TaskFilters $filters): string
    {
        // Default 0 so first Cache::increment sets it to 1 and changes the key
        $version = (int) Cache::get(self::LIST_VERSION_KEY, 0);

        return 'tasks.list.v' . $version . '.' . $filters->cacheKey();
    }

    private function itemCacheKey(int $id): string
    {
        return "tasks.item.{$id}";
    }
}
