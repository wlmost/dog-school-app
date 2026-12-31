<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * ActivityOutcome
 *
 * Whether the recorded `ActivityAction` succeeded or failed. Backed by
 * a plain string, see `App\Enums\ActivityAction` docblock for the
 * rationale against a database-level `enum` type.
 */
enum ActivityOutcome: string
{
    case Success = 'success';
    case Failure = 'failure';
}
