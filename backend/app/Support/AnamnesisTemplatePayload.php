<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Shared field validation rules and camelCase-to-snake_case mapping for
 * anamnesis template payloads.
 *
 * Used by `StoreAnamnesisTemplateRequest`, `UpdateAnamnesisTemplateRequest`
 * and `AnamnesisTemplateImportParser` so the three entry points (create,
 * update, JSON import) share a single definition of what a valid template
 * payload looks like. Deliberately stateless (no constructor, no
 * instance state) and unaware of the authenticated user — `trainer_id`
 * and `is_default` are never part of this payload; they are derived
 * server-side from the user's role by the controller.
 */
class AnamnesisTemplatePayload
{
    /**
     * Validation rules for the common template fields.
     *
     * Deliberately excludes `isDefault` — `is_default` is derived
     * server-side from the authenticated user's role, never accepted from
     * the request body (see `AnamnesisTemplateController::createTemplateWithQuestions()`).
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'questions' => ['array', 'max:100'],
            'questions.*.questionText' => ['required', 'string'],
            'questions.*.questionType' => ['required', 'string', 'in:text,textarea,select,multiselect,checkbox,radio,file'],
            'questions.*.options' => ['nullable', 'array'],
            'questions.*.options.*' => ['string'],
            'questions.*.isRequired' => ['boolean'],
            'questions.*.order' => ['integer', 'min:0'],
        ];
    }

    /**
     * Map validated camelCase input to the snake_case attributes used by
     * `AnamnesisTemplate`/`AnamnesisQuestion`.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function mapToAttributes(array $validated): array
    {
        return [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'questions' => isset($validated['questions'])
                ? array_map(self::mapQuestion(...), $validated['questions'])
                : [],
        ];
    }

    /**
     * Map a single validated question entry to its snake_case attributes.
     *
     * @param  array<string, mixed>  $question
     * @return array<string, mixed>
     */
    public static function mapQuestion(array $question): array
    {
        return [
            'question_text' => $question['questionText'],
            'question_type' => $question['questionType'],
            'options' => $question['options'] ?? null,
            'is_required' => $question['isRequired'] ?? false,
            'order' => $question['order'] ?? 0,
        ];
    }
}
