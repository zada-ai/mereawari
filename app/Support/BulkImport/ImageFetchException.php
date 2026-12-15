<?php

namespace App\Support\BulkImport;

use RuntimeException;

/** A product image URL could not be used; the message is meant for the seller. */
class ImageFetchException extends RuntimeException
{
}
