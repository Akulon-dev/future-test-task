<?php

namespace App\DTOs;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Http\Requests\StoreTaskRequest;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeInterface;

readonly class CreateTaskData
{
    public function __construct(
        public string $title,
        public ?string $description,
        public ?DateTimeInterface $dueDate,
        public TaskStatus $status,
        public TaskPriority $priority,
        public ?string $category,
    ) {}

    /**
     * @throws DateMalformedStringException
     */
    public static function fromRequest(StoreTaskRequest $request): self
    {
        $dueDate = $request->validated('due_date');
        $status = $request->validated('status');
        $priority = $request->validated('priority');

        return new self(
            title: $request->validated('title'),
            description: $request->validated('description'),
            dueDate: $dueDate ? new DateTimeImmutable($dueDate) : null,
            status: $status ? TaskStatus::from($status) : TaskStatus::Pending,
            priority: $priority ? TaskPriority::from($priority) : TaskPriority::Medium,
            category: $request->validated('category'),
        );
    }

    public function toArray(): array
    {
        return [
            'title'       => $this->title,
            'description' => $this->description,
            'due_date'    => $this->dueDate?->format('Y-m-d H:i:s'),
            'status'      => $this->status->value,
            'priority'    => $this->priority->value,
            'category'    => $this->category,
        ];
    }
}
