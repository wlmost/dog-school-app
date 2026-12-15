<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\AnamnesisTemplatePayload;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAnamnesisTemplateRequest extends FormRequest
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
        return AnamnesisTemplatePayload::rules();
    }

    /**
     * Get validated data with snake_case keys for database.
     *
     * Deliberately does not set `is_default` — it is no longer accepted
     * from the request body and is derived server-side from the
     * authenticated user's role (see
     * `AnamnesisTemplateController::createTemplateWithQuestions()`).
     *
     * @return array<string, mixed>
     */
    public function validatedSnakeCase(): array
    {
        return array_merge(
            ['trainer_id' => $this->user()->id],
            AnamnesisTemplatePayload::mapToAttributes($this->validated())
        );
    }
}
