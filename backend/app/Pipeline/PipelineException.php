<?php

namespace App\Pipeline;

use RuntimeException;

/**
 * A problem with the uploaded deck or the extractor that the user should see
 * as is (the message is shown on the deck page).
 */
class PipelineException extends RuntimeException
{
}
