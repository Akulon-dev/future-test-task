<?php

namespace App\Exceptions;

use RuntimeException;

class TaskNotFoundException extends RuntimeException
{
    public function __construct(int $id)
    {
        parent::__construct("Task #{$id} not found", 404);
    }
}
