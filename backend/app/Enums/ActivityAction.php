<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * ActivityAction
 *
 * Typed set of actions an `ActivityLog` entry can record. Backed by a
 * plain string (PHP 8.1+, allowed per CLAUDE.md Abschnitt 4.1) — the
 * `activity_logs.action` column stays a portable `string`, not a
 * database-level `enum` (see `design.md` Decision D5 for why).
 */
enum ActivityAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Restored = 'restored';
    case ForceDeleted = 'force_deleted';
    case Login = 'login';
    case Logout = 'logout';
    case AuthorizationDenied = 'authorization_denied';
}
