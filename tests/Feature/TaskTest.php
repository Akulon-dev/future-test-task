<?php

namespace Tests\Feature;

use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function printExchange(string $method, string $url, mixed $body, mixed $response): void
    {
        echo "\n" . str_repeat('=', 60) . "\n";
        echo "REQUEST:  {$method} {$url}\n";
        if ($body !== null) {
            echo 'BODY:     ' . json_encode($body, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        }
        echo "STATUS:   {$response->getStatusCode()}\n";
        echo 'RESPONSE: ' . json_encode($response->json(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        echo str_repeat('=', 60) . "\n";
    }

    // -----------------------------------------------------------------------
    // POST /api/tasks
    // -----------------------------------------------------------------------

    public function test_create_task_full(): void
    {
        $body = [
            'title'       => 'Задача1',
            'description' => 'Задача1 описание',
            'due_date'    => '2025-01-20T15:00:00',
            'priority'    => 'высокий',
            'category'    => 'Работа',
            'status'      => 'не выполнена',
        ];

        $response = $this->postJson('/api/tasks', $body);
        $this->printExchange('POST', '/api/tasks', $body, $response);

        $response->assertStatus(201)
            ->assertJson(['message' => 'Task created successfully'])
            ->assertJsonPath('data.title', 'Задача1')
            ->assertJsonPath('data.priority', 'высокий')
            ->assertJsonStructure(['message', 'data' => ['id', 'title', 'status', 'priority', 'category']]);

        $this->assertDatabaseHas('tasks', ['title' => 'Задача1', 'priority' => 'высокий']);
    }

    public function test_create_task_minimal(): void
    {
        $body = ['title' => 'Минимальная задача'];

        $response = $this->postJson('/api/tasks', $body);
        $this->printExchange('POST', '/api/tasks', $body, $response);

        $response->assertStatus(201)
            ->assertJson(['message' => 'Task created successfully'])
            ->assertJsonPath('data.title', 'Минимальная задача');
    }

    public function test_create_task_missing_title_returns_422(): void
    {
        $body = ['description' => 'Нет названия'];

        $response = $this->postJson('/api/tasks', $body);
        $this->printExchange('POST', '/api/tasks', $body, $response);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    }

    public function test_create_task_title_too_long_returns_422(): void
    {
        $body = ['title' => str_repeat('A', 256)];

        $response = $this->postJson('/api/tasks', $body);
        $this->printExchange('POST', '/api/tasks', $body, $response);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['title']);
    }

    public function test_create_task_invalid_priority_returns_422(): void
    {
        $body = ['title' => 'Тест', 'priority' => 'ultra'];

        $response = $this->postJson('/api/tasks', $body);
        $this->printExchange('POST', '/api/tasks', $body, $response);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['priority']);
    }

    // -----------------------------------------------------------------------
    // GET /api/tasks
    // -----------------------------------------------------------------------

    public function test_list_tasks_empty(): void
    {
        $response = $this->getJson('/api/tasks');
        $this->printExchange('GET', '/api/tasks', null, $response);

        $response->assertStatus(200)
            ->assertJson(['data' => []])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_list_tasks_returns_all(): void
    {
        Task::factory()->count(3)->create();

        $response = $this->getJson('/api/tasks');
        $this->printExchange('GET', '/api/tasks', null, $response);

        $response->assertStatus(200)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonCount(3, 'data');
    }

    public function test_search_by_title(): void
    {
        Task::factory()->create(['title' => 'Купить молоко']);
        Task::factory()->create(['title' => 'Написать отчёт']);

        $response = $this->getJson('/api/tasks?search=молоко');
        $this->printExchange('GET', '/api/tasks?search=молоко', null, $response);

        $response->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Купить молоко');
    }

    public function test_search_no_match(): void
    {
        Task::factory()->create(['title' => 'Купить молоко']);

        $response = $this->getJson('/api/tasks?search=несуществующее');
        $this->printExchange('GET', '/api/tasks?search=несуществующее', null, $response);

        $response->assertStatus(200)
            ->assertJsonPath('meta.total', 0);
    }

    public function test_search_is_case_insensitive_cyrillic(): void
    {
        Task::factory()->create(['title' => 'Купить Молоко']);

        $response = $this->getJson('/api/tasks?search=молоко');
        $this->printExchange('GET', '/api/tasks?search=молоко', null, $response);

        $response->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Купить Молоко');
    }

    public function test_filter_by_status(): void
    {
        Task::factory()->create(['title' => 'Готово', 'status' => 'выполнена']);
        Task::factory()->create(['title' => 'В работе', 'status' => 'не выполнена']);

        $response = $this->getJson('/api/tasks?status=' . urlencode('выполнена'));
        $this->printExchange('GET', '/api/tasks?status=выполнена', null, $response);

        $response->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Готово');
    }

    public function test_filter_by_priority_and_category(): void
    {
        Task::factory()->create(['title' => 'A', 'priority' => 'высокий', 'category' => 'Работа']);
        Task::factory()->create(['title' => 'B', 'priority' => 'низкий', 'category' => 'Работа']);
        Task::factory()->create(['title' => 'C', 'priority' => 'высокий', 'category' => 'Дом']);

        $response = $this->getJson('/api/tasks?priority=' . urlencode('высокий') . '&category=' . urlencode('Работа'));
        $this->printExchange('GET', '/api/tasks?priority=высокий&category=Работа', null, $response);

        $response->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'A');
    }

    public function test_filter_by_due_date_range(): void
    {
        Task::factory()->create(['title' => 'Рано', 'due_date' => '2025-01-05 10:00:00']);
        Task::factory()->create(['title' => 'В окне', 'due_date' => '2025-01-15 10:00:00']);
        Task::factory()->create(['title' => 'Поздно', 'due_date' => '2025-02-01 10:00:00']);

        $response = $this->getJson('/api/tasks?due_from=2025-01-10T00:00:00&due_to=2025-01-20T00:00:00');
        $this->printExchange('GET', '/api/tasks?due_from=...&due_to=...', null, $response);

        $response->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'В окне');
    }

    public function test_sort_by_due_date_asc(): void
    {
        Task::factory()->create(['title' => 'Последняя', 'due_date' => '2025-03-01 10:00:00']);
        Task::factory()->create(['title' => 'Первая',    'due_date' => '2025-01-01 10:00:00']);

        $response = $this->getJson('/api/tasks?sort=due_date&order=asc');
        $this->printExchange('GET', '/api/tasks?sort=due_date&order=asc', null, $response);

        $response->assertStatus(200)
            ->assertJsonPath('data.0.title', 'Первая')
            ->assertJsonPath('data.1.title', 'Последняя');
    }

    public function test_sort_by_created_at_desc(): void
    {
        Task::factory()->create(['title' => 'Задача 1']);
        Task::factory()->create(['title' => 'Задача 2']);

        $response = $this->getJson('/api/tasks?sort=created_at&order=desc');
        $this->printExchange('GET', '/api/tasks?sort=created_at&order=desc', null, $response);

        $response->assertStatus(200)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_pagination_page_size(): void
    {
        Task::factory()->count(15)->create();

        $response = $this->getJson('/api/tasks?page=1&per_page=5');
        $this->printExchange('GET', '/api/tasks?page=1&per_page=5', null, $response);

        $response->assertStatus(200)
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.total', 15)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.current_page', 1);
    }

    public function test_pagination_second_page(): void
    {
        Task::factory()->count(7)->create();

        $response = $this->getJson('/api/tasks?page=2&per_page=5');
        $this->printExchange('GET', '/api/tasks?page=2&per_page=5', null, $response);

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 2);
    }

    // -----------------------------------------------------------------------
    // GET /api/tasks/{id}
    // -----------------------------------------------------------------------

    public function test_get_task_by_id(): void
    {
        $task = Task::factory()->create([
            'title'    => 'Получить меня',
            'category' => 'Дом',
        ]);

        $response = $this->getJson("/api/tasks/{$task->id}");
        $this->printExchange('GET', "/api/tasks/{$task->id}", null, $response);

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $task->id)
            ->assertJsonPath('data.title', 'Получить меня')
            ->assertJsonPath('data.category', 'Дом')
            ->assertJsonStructure(['data' => ['id', 'title', 'description', 'due_date', 'created_at', 'status', 'priority', 'category']]);
    }

    public function test_get_task_not_found(): void
    {
        $response = $this->getJson('/api/tasks/9999');
        $this->printExchange('GET', '/api/tasks/9999', null, $response);

        $response->assertStatus(404)
            ->assertJsonPath('status', 404)
            ->assertJsonStructure(['type', 'title', 'status', 'detail']);
    }

    // -----------------------------------------------------------------------
    // PUT /api/tasks/{id}
    // -----------------------------------------------------------------------

    public function test_update_task_full(): void
    {
        $task = Task::factory()->create(['title' => 'Старое название']);

        $body = [
            'title'       => 'Задача2',
            'description' => 'Задача2 описание обновленное',
            'due_date'    => '2025-01-25T18:00:00',
            'priority'    => 'низкий',
            'status'      => 'выполнена',
        ];

        $response = $this->putJson("/api/tasks/{$task->id}", $body);
        $this->printExchange('PUT', "/api/tasks/{$task->id}", $body, $response);

        $response->assertStatus(200)
            ->assertJson(['message' => 'Task updated successfully'])
            ->assertJsonPath('data.title', 'Задача2')
            ->assertJsonPath('data.status', 'выполнена')
            ->assertJsonPath('data.priority', 'низкий')
            ->assertJsonStructure(['message', 'data' => ['id', 'title', 'status', 'priority']]);

        $this->assertDatabaseHas('tasks', [
            'id'     => $task->id,
            'title'  => 'Задача2',
            'status' => 'выполнена',
        ]);
    }

    public function test_update_task_partial(): void
    {
        $task = Task::factory()->create(['title' => 'Частичное обновление']);

        $body = ['status' => 'выполнена'];

        $response = $this->putJson("/api/tasks/{$task->id}", $body);
        $this->printExchange('PUT', "/api/tasks/{$task->id}", $body, $response);

        $response->assertStatus(200)
            ->assertJsonPath('data.title', 'Частичное обновление')
            ->assertJsonPath('data.status', 'выполнена');

        $this->assertDatabaseHas('tasks', [
            'id'     => $task->id,
            'title'  => 'Частичное обновление',
            'status' => 'выполнена',
        ]);
    }

    public function test_update_task_not_found(): void
    {
        $body = ['title' => 'Не найдено'];

        $response = $this->putJson('/api/tasks/9999', $body);
        $this->printExchange('PUT', '/api/tasks/9999', $body, $response);

        $response->assertStatus(404)
            ->assertJsonStructure(['type', 'title', 'status', 'detail']);
    }

    // -----------------------------------------------------------------------
    // Оптимистичная блокировка (If-Unmodified-Since)
    // -----------------------------------------------------------------------

    public function test_update_conflict_when_modified_since_snapshot(): void
    {
        $task = Task::factory()->create(['title' => 'Общая задача']);
        $staleSnapshot = $task->updated_at->copy()->subMinute()->toIso8601String();

        $response = $this->withHeader('If-Unmodified-Since', $staleSnapshot)
            ->putJson("/api/tasks/{$task->id}", ['title' => 'Моё изменение']);
        $this->printExchange('PUT', "/api/tasks/{$task->id} (If-Unmodified-Since: устаревший)", ['title' => 'Моё изменение'], $response);

        $response->assertStatus(409)
            ->assertJsonPath('status', 409)
            ->assertJsonStructure(['type', 'title', 'status', 'detail']);
    }

    public function test_update_succeeds_with_current_snapshot(): void
    {
        $task = Task::factory()->create(['title' => 'Свежая задача']);
        $current = $task->updated_at->toIso8601String();

        $response = $this->withHeader('If-Unmodified-Since', $current)
            ->putJson("/api/tasks/{$task->id}", ['title' => 'Обновлено']);
        $this->printExchange('PUT', "/api/tasks/{$task->id} (If-Unmodified-Since: актуальный)", ['title' => 'Обновлено'], $response);

        $response->assertStatus(200)
            ->assertJsonPath('data.title', 'Обновлено');
    }

    // -----------------------------------------------------------------------
    // DELETE /api/tasks/{id}
    // -----------------------------------------------------------------------

    public function test_delete_task(): void
    {
        $task = Task::factory()->create(['title' => 'Удали меня']);

        $response = $this->deleteJson("/api/tasks/{$task->id}");
        $this->printExchange('DELETE', "/api/tasks/{$task->id}", null, $response);

        $response->assertStatus(200)
            ->assertJson(['message' => 'Task deleted successfully']);

        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
    }

    public function test_delete_task_not_found(): void
    {
        $response = $this->deleteJson('/api/tasks/9999');
        $this->printExchange('DELETE', '/api/tasks/9999', null, $response);

        $response->assertStatus(404)
            ->assertJsonStructure(['type', 'title', 'status', 'detail']);
    }
}
