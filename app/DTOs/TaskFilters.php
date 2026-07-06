<?php

namespace App\DTOs;

use App\Http\Requests\TaskListRequest;

readonly class TaskFilters
{
    private const array SORTABLE = ['due_date', 'created_at'];
    private const int MAX_PER_PAGE = 100;

    public function __construct(
        public ?string $search = null,
        public ?string $sort = null,
        public string $order = 'asc',
        public ?string $status = null,
        public ?string $priority = null,
        public ?string $category = null,
        public ?string $dueFrom = null,
        public ?string $dueTo = null,
        public int $perPage = 10,
        public int $page = 1,
    ) {}

    public static function fromRequest(TaskListRequest $request): self
    {
        return new self(
            search: $request->validated('search'),
            sort: in_array($request->validated('sort'), self::SORTABLE, true) ? $request->validated('sort') : null,
            order: $request->validated('order') === 'desc' ? 'desc' : 'asc',
            status: $request->validated('status'),
            priority: $request->validated('priority'),
            category: $request->validated('category'),
            dueFrom: $request->validated('due_from'),
            dueTo: $request->validated('due_to'),
            perPage: min((int) ($request->validated('per_page') ?? 10), self::MAX_PER_PAGE),
            page: (int) ($request->validated('page') ?? 1),
        );
    }

    /**
     * Стабильный ключ для кэширования результата выборки.
     */
    public function cacheKey(): string
    {
        return md5(serialize([
            $this->search, $this->sort, $this->order,
            $this->status, $this->priority, $this->category,
            $this->dueFrom, $this->dueTo, $this->perPage, $this->page,
        ]));
    }
}
