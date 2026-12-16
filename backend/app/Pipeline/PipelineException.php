<?php

namespace App\Pipeline;

use RuntimeException;

/**
 * A problem with the uploaded deck or the extractor that the user should see
 * as is (the message is shown on the deck page).
 *
 * "Busy" means the AI could not take the request right now (quota used up, overloaded,
 * no connection): the same upload will likely work a few minutes later.
 */
class PipelineException extends RuntimeException
{
    public bool $busy = false;

    public static function busy(string $message): self
    {
        $e = new self($message);
        $e->busy = true;

        return $e;
    }
}
