<?php

namespace App\DTOs;

use App\Http\Requests\UpdateTaskRequest;
use DateMalformedStringException;
use DateTimeImmutable;

/**
 * Частичное обновление: содержит только те поля, что реально пришли в запросе.
 */
readonly class UpdateTaskData
{
    /**
     * @param array<string, mixed> $attributes
     */
    private function __construct(private array $attributes) {}

    /**
     * @throws DateMalformedStringException
     */
    public static function fromRequest(UpdateTaskRequest $request): self
    {
        $validated = $request->validated();

        if (array_key_exists('due_date', $validated) && $validated['due_date'] !== null) {
            $validated['due_date'] = (new DateTimeImmutable($validated['due_date']))->format('Y-m-d H:i:s');
        }

        return new self($validated);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->attributes;
    }
}
