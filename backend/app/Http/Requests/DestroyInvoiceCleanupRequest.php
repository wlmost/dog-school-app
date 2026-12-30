<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * DestroyInvoiceCleanupRequest
 *
 * Validates the mandatory justification for permanently deleting a
 * non-draft invoice via the admin-only cleanup endpoint (see
 * `openspec/changes/add-invoice-cleanup-audit-log/design.md`
 * Entscheidung 4).
 */
class DestroyInvoiceCleanupRequest extends FormRequest
{
    /**
     * Authorization is delegated to the `can:admin` route middleware
     * (see `routes/api.php`), not performed here — same project
     * convention as {@see StoreCourseRunRequest}.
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
            'reason' => ['required', 'string', 'min:10'],
        ];
    }

    /**
     * Get custom attribute names for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reason' => 'Begründung',
        ];
    }
}
