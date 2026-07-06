<?php

namespace Tests\Feature;

use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Тесты кэширования и инвалидации против РЕАЛЬНОГО (сериализующего) стора `database`.
 *
 * Основной набор (TaskTest) гоняется на `array`-сторе, который не сериализует значения
 * и хранит объекты по ссылке — из-за этого он прятал реальные баги:
 *   1) ORM-объекты (paginator/модель) не переживали serialize/unserialize;
 *   2) Cache::increment не создавал отсутствующий версионный ключ → список не инвалидировался.
 * Здесь эти сценарии закрыты явно.
 */
class TaskCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Заставляем кэш реально сериализовать значения (как в проде: database/redis/file)
        config(['cache.default' => 'database']);
        Cache::flush();
    }

    // -----------------------------------------------------------------------
    // Список кэшируется
    // -----------------------------------------------------------------------

    public function test_list_is_served_from_cache_until_invalidated(): void
    {
        // Кэшируем пустой список
        $this->getJson('/api/tasks')->assertStatus(200)->assertJsonPath('meta.total', 0);

        // Пишем в БД в обход сервиса (без инвалидации) — кэш об этом «не знает»
        Task::factory()->create(['title' => 'Мимо кэша']);

        // Список всё ещё из кэша — это и есть работающее кэширование
        $this->getJson('/api/tasks')->assertStatus(200)->assertJsonPath('meta.total', 0);
    }

    public function test_list_cache_expires_after_ttl(): void
    {
        $this->getJson('/api/tasks')->assertJsonPath('meta.total', 0);

        Task::factory()->create(['title' => 'Появится после TTL']);

        // По истечении TTL (5 мин) кэш протухает и отдаёт свежие данные даже без инвалидации
        $this->travel(6)->minutes();

        $this->getJson('/api/tasks')->assertJsonPath('meta.total', 1);
    }

    // -----------------------------------------------------------------------
    // Инвалидация списка на каждом мутирующем действии
    // -----------------------------------------------------------------------

    public function test_list_cache_invalidated_after_create(): void
    {
        $this->getJson('/api/tasks')->assertJsonPath('meta.total', 0);

        $this->postJson('/api/tasks', ['title' => 'Создана'])->assertStatus(201);

        $this->getJson('/api/tasks')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Создана');
    }

    public function test_list_cache_invalidated_after_update(): void
    {
        $task = Task::factory()->create(['title' => 'До обновления']);
        $this->getJson('/api/tasks')->assertJsonPath('data.0.title', 'До обновления'); // кэш

        $this->putJson("/api/tasks/{$task->id}", ['title' => 'После обновления'])->assertStatus(200);

        $this->getJson('/api/tasks')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'После обновления');
    }

    public function test_list_cache_invalidated_after_delete(): void
    {
        $task = Task::factory()->create(['title' => 'На удаление']);
        $this->getJson('/api/tasks')->assertJsonPath('meta.total', 1); // кэш

        $this->deleteJson("/api/tasks/{$task->id}")->assertStatus(200);

        $this->getJson('/api/tasks')->assertJsonPath('meta.total', 0);
    }

    // -----------------------------------------------------------------------
    // Item-кэш: кэшируется и инвалидируется
    // -----------------------------------------------------------------------

    public function test_item_is_served_from_cache_until_invalidated(): void
    {
        $task = Task::factory()->create(['title' => 'Оригинал']);
        $this->getJson("/api/tasks/{$task->id}")->assertJsonPath('data.title', 'Оригинал'); // кэш

        // Меняем строку в обход сервиса — item-кэш не сброшен
        $task->update(['title' => 'Изменено в БД']);

        $this->getJson("/api/tasks/{$task->id}")->assertJsonPath('data.title', 'Оригинал');
    }

    public function test_item_cache_invalidated_after_update(): void
    {
        $task = Task::factory()->create(['title' => 'Старое', 'status' => 'не выполнена']);
        $this->getJson("/api/tasks/{$task->id}")->assertJsonPath('data.title', 'Старое'); // кэш

        $this->putJson("/api/tasks/{$task->id}", ['title' => 'Новое', 'status' => 'выполнена'])
            ->assertStatus(200);

        $this->getJson("/api/tasks/{$task->id}")
            ->assertJsonPath('data.title', 'Новое')
            ->assertJsonPath('data.status', 'выполнена');
    }

    public function test_item_cache_invalidated_after_delete_returns_404(): void
    {
        $task = Task::factory()->create();
        $this->getJson("/api/tasks/{$task->id}")->assertStatus(200); // кэш

        $this->deleteJson("/api/tasks/{$task->id}")->assertStatus(200);

        $this->getJson("/api/tasks/{$task->id}")->assertStatus(404);
    }

    // -----------------------------------------------------------------------
    // Сериализация: типы и мета переживают кэш
    // -----------------------------------------------------------------------

    public function test_cached_list_preserves_data_meta_and_types(): void
    {
        Task::factory()->count(15)->create();

        // Первый вызов — из БД и кэшируется; второй — из кэша. Оба идентичны по структуре.
        $first = $this->getJson('/api/tasks?per_page=5&page=1')->assertStatus(200);
        $second = $this->getJson('/api/tasks?per_page=5&page=1')->assertStatus(200);

        foreach ([$first, $second] as $response) {
            $response
                ->assertJsonCount(5, 'data')
                ->assertJsonPath('meta.total', 15)
                ->assertJsonPath('meta.per_page', 5)
                ->assertJsonPath('meta.last_page', 3)
                ->assertJsonStructure([
                    'data' => [['id', 'title', 'status', 'priority', 'created_at', 'updated_at']],
                    'meta' => ['current_page', 'last_page', 'per_page', 'total'],
                ]);
        }

        $this->assertSame($first->json('data'), $second->json('data'));
    }

    public function test_item_from_cache_has_correct_scalar_types(): void
    {
        $task = Task::factory()->create([
            'title'    => 'Типизированная',
            'status'   => 'выполнена',
            'priority' => 'высокий',
        ]);

        $this->getJson("/api/tasks/{$task->id}"); // прогрев кэша

        $data = $this->getJson("/api/tasks/{$task->id}")->assertStatus(200)->json('data');

        $this->assertIsInt($data['id']);
        $this->assertSame('выполнена', $data['status']);   // enum → строковое значение
        $this->assertSame('высокий', $data['priority']);
    }

    // -----------------------------------------------------------------------
    // Разные параметры кэшируются независимо
    // -----------------------------------------------------------------------

    public function test_different_filters_are_cached_independently(): void
    {
        Task::factory()->create(['title' => 'Рабочая', 'category' => 'Работа']);
        Task::factory()->create(['title' => 'Домашняя', 'category' => 'Дом']);

        // Кэшируем два разных запроса
        $this->getJson('/api/tasks?category=' . urlencode('Работа'))
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Рабочая');

        $this->getJson('/api/tasks?category=' . urlencode('Дом'))
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Домашняя');

        // Ключи не перепутались — повторные запросы отдают свои данные
        $this->getJson('/api/tasks?category=' . urlencode('Работа'))
            ->assertJsonPath('data.0.title', 'Рабочая');
        $this->getJson('/api/tasks?category=' . urlencode('Дом'))
            ->assertJsonPath('data.0.title', 'Домашняя');
    }

    public function test_create_only_invalidates_list_not_unrelated_item(): void
    {
        $task = Task::factory()->create(['title' => 'Существующая']);
        $this->getJson("/api/tasks/{$task->id}")->assertJsonPath('data.title', 'Существующая'); // item-кэш

        // Создание другой задачи не должно ломать item-кэш существующей
        $this->postJson('/api/tasks', ['title' => 'Новая'])->assertStatus(201);

        $this->getJson("/api/tasks/{$task->id}")->assertJsonPath('data.title', 'Существующая');
    }
}
