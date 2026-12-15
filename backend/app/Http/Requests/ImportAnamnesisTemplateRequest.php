<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the uploaded file for the anamnesis template JSON import.
 *
 * Deliberately has **no** `mimes:json` rule: browsers/clients send
 * inconsistent MIME types for `.json` files (`application/json`,
 * `text/plain`, `application/octet-stream`), so a `mimes` rule would
 * reject valid uploads. Whether the content is actually valid JSON in the
 * expected schema is decided by `AnamnesisTemplateImportParser::parse()`
 * instead (see `design.md` Teil A, Entscheidung 1).
 */
class ImportAnamnesisTemplateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Always true — the actual authorization (`create` ability) happens in
     * `AnamnesisTemplateController::import()`, matching the pattern of
     * `StoreAnamnesisTemplateRequest`.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:1024'], // 1 MB, see design.md Teil A, Entscheidung 2
        ];
    }
}
