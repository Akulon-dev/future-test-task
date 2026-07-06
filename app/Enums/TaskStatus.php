<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Done = 'выполнена';
    case Pending = 'не выполнена';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
