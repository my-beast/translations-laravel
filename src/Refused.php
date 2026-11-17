<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel;

use RuntimeException;

/** The service did not take a call: its own words why, its status, and the refusal's type when it names one. */
final class Refused extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 0, public readonly ?string $type = null)
    {
        parent::__construct($message);
    }
}
