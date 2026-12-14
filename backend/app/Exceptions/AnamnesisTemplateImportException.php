<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Services\AnamnesisTemplateImportParser;

/**
 * AnamnesisTemplateImportException
 *
 * Thrown by {@see AnamnesisTemplateImportParser::parse()} when an uploaded
 * JSON file either does not contain syntactically valid JSON or does not
 * match the anamnesis template schema (`App\Support\AnamnesisTemplatePayload::rules()`).
 *
 * The controller catches this exception and responds with HTTP 422 and the
 * exception's message (see `design.md` Teil A, Entscheidung 5) — there is no
 * global exception mapping for it (`backend/bootstrap/app.php` has an empty
 * `withExceptions()` block, consistent with the precedent set by
 * {@see InvoiceOverpaymentException}).
 */
class AnamnesisTemplateImportException extends \RuntimeException {}
