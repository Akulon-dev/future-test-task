<?php

namespace App\Enums;

enum TaskPriority: string
{
    case Low = 'низкий';
    case Medium = 'средний';
    case High = 'высокий';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
