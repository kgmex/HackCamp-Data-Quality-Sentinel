<?php
declare(strict_types=1);

namespace App\Services;

/** An upload rejection with a deliberately user-safe message. */
final class CsvUploadException extends \RuntimeException {}
