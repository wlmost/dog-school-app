<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AnamnesisTemplateImportException;
use App\Support\AnamnesisTemplatePayload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

/**
 * AnamnesisTemplateImportParser
 *
 * Turns an uploaded JSON file into the same validated, snake_case
 * attribute array that `AnamnesisTemplateController::createTemplateWithQuestions()`
 * expects from `store()` — the JSON-import entry point reuses the exact
 * schema of `App\Support\AnamnesisTemplatePayload` rather than introducing
 * a separate import format (`design.md` Teil A, Goals/Entscheidung 4).
 *
 * Reads the file exclusively into memory via `UploadedFile::get()` — never
 * `Storage::put()`/`move()` — because shared hosting restricts filesystem
 * access on demo/production (`CLAUDE.md` Abschnitt 3/4.3). No trace of the
 * uploaded file survives the request.
 *
 * Deliberately uses `json_decode()` with `JSON_THROW_ON_ERROR` inside a
 * try/catch against `\JsonException` instead of `json_validate()`, which
 * is a PHP 8.3+ function forbidden by `CLAUDE.md` Abschnitt 4.1 (the
 * project's minimum target is PHP 8.2).
 */
class AnamnesisTemplateImportParser
{
    /**
     * @return array<string, mixed> the same shape as
     *                              `AnamnesisTemplatePayload::mapToAttributes()`
     *
     * @throws AnamnesisTemplateImportException when the file does not contain
     *                                          valid JSON or the decoded
     *                                          content does not match
     *                                          `AnamnesisTemplatePayload::rules()`
     */
    public function parse(UploadedFile $file): array
    {
        try {
            $decoded = json_decode($file->get(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new AnamnesisTemplateImportException('Die Datei enthält kein gültiges JSON.');
        }

        if (! is_array($decoded)) {
            throw new AnamnesisTemplateImportException('Die JSON-Datei muss ein Objekt mit Vorlagendaten enthalten.');
        }

        $validator = Validator::make($decoded, AnamnesisTemplatePayload::rules());

        if ($validator->fails()) {
            throw new AnamnesisTemplateImportException(
                'Ungültige Vorlagendaten: '.$validator->errors()->first()
            );
        }

        return AnamnesisTemplatePayload::mapToAttributes($validator->validated());
    }
}
