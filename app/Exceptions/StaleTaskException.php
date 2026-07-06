<?php

namespace App\Exceptions;

use RuntimeException;

class StaleTaskException extends RuntimeException
{
    public function __construct(int $id)
    {
        parent::__construct("Task #{$id} was modified by another request", 409);
    }
}
