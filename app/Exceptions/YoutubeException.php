<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class YoutubeException extends RuntimeException
{
    public function __construct(string $errorCode, int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($errorCode, $code, $previous);
    }
}
