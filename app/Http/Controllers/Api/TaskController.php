<?php

namespace App\Http\Controllers\Api;

use App\DTOs\CreateTaskData;
use App\DTOs\TaskFilters;
use App\DTOs\UpdateTaskData;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\TaskListRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Services\TaskService;
use DateMalformedStringException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    description: 'REST API для управления списком задач. Поддерживает создание, просмотр, редактирование и удаление задач с поиском, фильтрацией, сортировкой и пагинацией.',
    title: 'Task Manager API'
)]
#[OA\Tag(name: 'Tasks', description: 'Операции с задачами')]
#[OA\Schema(
    schema: 'Task',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'title', type: 'string', example: 'Задача1'),
        new OA\Property(property: 'description', type: 'string', example: 'Описание задачи', nullable: true),
        new OA\Property(property: 'due_date', type: 'string', format: 'date-time', example: '2025-01-20T15:00:00+00:00', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', example: '2025-01-15T10:00:00+00:00'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', example: '2025-01-15T10:00:00+00:00'),
        new OA\Property(property: 'status', type: 'string', example: 'не выполнена', enum: ['выполнена', 'не выполнена']),
        new OA\Property(property: 'priority', type: 'string', example: 'высокий', enum: ['низкий', 'средний', 'высокий']),
        new OA\Property(property: 'category', type: 'string', example: 'Работа', nullable: true),
    ]
)]
#[OA\Schema(
    schema: 'TaskCreate',
    required: ['title'],
    properties: [
        new OA\Property(property: 'title', type: 'string', example: 'Задача1', maxLength: 255),
        new OA\Property(property: 'description', type: 'string', example: 'Задача1 описание', nullable: true),
        new OA\Property(property: 'due_date', type: 'string', format: 'date-time', example: '2025-01-20T15:00:00', nullable: true),
        new OA\Property(property: 'status', type: 'string', example: 'не выполнена', enum: ['выполнена', 'не выполнена']),
        new OA\Property(property: 'priority', type: 'string', example: 'высокий', enum: ['низкий', 'средний', 'высокий']),
        new OA\Property(property: 'category', type: 'string', example: 'Работа', nullable: true, maxLength: 100),
    ]
)]
#[OA\Schema(
    schema: 'TaskUpdate',
    properties: [
        new OA\Property(property: 'title', type: 'string', example: 'Задача2', maxLength: 255),
        new OA\Property(property: 'description', type: 'string', example: 'Обновлённое описание', nullable: true),
        new OA\Property(property: 'due_date', type: 'string', format: 'date-time', example: '2025-01-25T18:00:00', nullable: true),
        new OA\Property(property: 'status', type: 'string', example: 'выполнена', enum: ['выполнена', 'не выполнена']),
        new OA\Property(property: 'priority', type: 'string', example: 'низкий', enum: ['низкий', 'средний', 'высокий']),
        new OA\Property(property: 'category', type: 'string', example: 'Дом', nullable: true, maxLength: 100),
    ]
)]
#[OA\Schema(
    schema: 'Problem',
    description: 'Ошибка в формате RFC 7807 (application/problem+json)',
    properties: [
        new OA\Property(property: 'type', type: 'string', example: 'about:blank'),
        new OA\Property(property: 'title', type: 'string', example: 'Not Found'),
        new OA\Property(property: 'status', type: 'integer', example: 404),
        new OA\Property(property: 'detail', type: 'string', example: 'Task #1 not found'),
    ]
)]
class TaskController extends Controller
{
    public function __construct(private readonly TaskService $taskService) {}

    #[OA\Get(
        path: '/api/tasks',
        description: 'Возвращает постраничный список задач с поиском, фильтрацией и сортировкой',
        summary: 'Получить список задач',
        tags: ['Tasks'],
        parameters: [
            new OA\Parameter(name: 'search', description: 'Поиск по названию (регистронезависимый, вкл. кириллицу)', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'sort', description: 'Поле сортировки', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['due_date', 'created_at'])),
            new OA\Parameter(name: 'order', description: 'Направление сортировки', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'asc')),
            new OA\Parameter(name: 'status', description: 'Фильтр по статусу', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['выполнена', 'не выполнена'])),
            new OA\Parameter(name: 'priority', description: 'Фильтр по приоритету', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['низкий', 'средний', 'высокий'])),
            new OA\Parameter(name: 'category', description: 'Фильтр по категории', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'due_from', description: 'Срок выполнения от (>=)', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date-time')),
            new OA\Parameter(name: 'due_to', description: 'Срок выполнения до (<=)', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date-time')),
            new OA\Parameter(name: 'page', description: 'Номер страницы', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', description: 'Размер страницы (макс. 100)', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 10)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Список задач',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Task')),
                        new OA\Property(property: 'meta', properties: [
                            new OA\Property(property: 'current_page', type: 'integer', example: 1),
                            new OA\Property(property: 'last_page', type: 'integer', example: 3),
                            new OA\Property(property: 'per_page', type: 'integer', example: 10),
                            new OA\Property(property: 'total', type: 'integer', example: 25),
                        ], type: 'object'),
                    ]
                )
            ),
        ]
    )]
    public function index(TaskListRequest $request): AnonymousResourceCollection
    {
        $tasks = $this->taskService->getList(TaskFilters::fromRequest($request));

        return TaskResource::collection($tasks);
    }

    /**
     * @throws DateMalformedStringException
     */
    #[OA\Post(
        path: '/api/tasks',
        summary: 'Создать задачу',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/TaskCreate')
        ),
        tags: ['Tasks'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'Задача создана',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', ref: '#/components/schemas/Task'),
                        new OA\Property(property: 'message', type: 'string', example: 'Task created successfully'),
                    ]
                )
            ),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ]
    )]
    public function store(StoreTaskRequest $request): JsonResponse
    {
        $task = $this->taskService->create(CreateTaskData::fromRequest($request));

        return TaskResource::make($task)
            ->additional(['message' => 'Task created successfully'])
            ->response()
            ->setStatusCode(201);
    }

    #[OA\Get(
        path: '/api/tasks/{id}',
        summary: 'Получить задачу по ID',
        tags: ['Tasks'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Задача найдена', content: new OA\JsonContent(ref: '#/components/schemas/Task')),
            new OA\Response(response: 404, description: 'Задача не найдена', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ]
    )]
    public function show(int $id): TaskResource
    {
        return new TaskResource($this->taskService->getById($id));
    }

    /**
     * @throws DateMalformedStringException
     */
    #[OA\Put(
        path: '/api/tasks/{id}',
        summary: 'Обновить задачу',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/TaskUpdate')
        ),
        tags: ['Tasks'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(
                name: 'If-Unmodified-Since',
                description: 'Оптимистичная блокировка: updated_at, полученный клиентом ранее. При изменении задачи другим запросом вернётся 409.',
                in: 'header',
                required: false,
                schema: new OA\Schema(type: 'string', format: 'date-time')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Задача обновлена',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', ref: '#/components/schemas/Task'),
                        new OA\Property(property: 'message', type: 'string', example: 'Task updated successfully'),
                    ]
                )
            ),
            new OA\Response(response: 404, description: 'Задача не найдена', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 409, description: 'Конфликт: задача изменена другим запросом', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ]
    )]
    public function update(UpdateTaskRequest $request, int $id): JsonResponse
    {
        $task = $this->taskService->update(
            $id,
            UpdateTaskData::fromRequest($request),
            $request->header('If-Unmodified-Since'),
        );

        return TaskResource::make($task)
            ->additional(['message' => 'Task updated successfully'])
            ->response();
    }

    #[OA\Delete(
        path: '/api/tasks/{id}',
        summary: 'Удалить задачу',
        tags: ['Tasks'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Задача удалена',
                content: new OA\JsonContent(
                    properties: [new OA\Property(property: 'message', type: 'string', example: 'Task deleted successfully')]
                )
            ),
            new OA\Response(response: 404, description: 'Задача не найдена', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $this->taskService->delete($id);

        return response()->json(['message' => 'Task deleted successfully']);
    }
}
