<?php

namespace App\Support\BulkImport;

use RuntimeException;

/** One product in the file is wrong. The runner records the messages and carries on with the next product. */
class ImportRowException extends RuntimeException
{
    /** @param list<string> $messages */
    public function __construct(public readonly array $messages)
    {
        parent::__construct(implode('; ', $messages));
    }
}
