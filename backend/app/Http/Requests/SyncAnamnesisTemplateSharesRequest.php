<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the body of `PUT /api/v1/anamnesis-templates/{anamnesisTemplate}/shares`.
 *
 * Authorization (ownership of the template, `is_default` rejection) is
 * handled in `AnamnesisTemplateController::syncShares()`, matching the
 * pattern of the other anamnesis template requests — this class only
 * validates the shape of `trainerIds`.
 */
class SyncAnamnesisTemplateSharesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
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
            'trainerIds' => ['present', 'array'],
            'trainerIds.*' => ['integer', Rule::exists('users', 'id')->where('role', 'trainer')],
        ];
    }

    /**
     * Get the validated `trainerIds` as a plain list of integers.
     *
     * @return array<int, int>
     */
    public function trainerIds(): array
    {
        return $this->validated()['trainerIds'];
    }
}
