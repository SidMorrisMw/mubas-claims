<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The claim is missing something it needs before it can be submitted.
 * Carries the individual messages so the lecturer is told each one.
 */
class ClaimNotReadyException extends RuntimeException
{
    /**
     * @param  array<int, string>  $missing
     */
    public function __construct(public readonly array $missing)
    {
        parent::__construct('This claim is not ready to submit: '.implode(' ', $missing));
    }
}
