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
     * Single source of truth for valid `questionType` values, shared by
     * this class' own `rules()` and by `UpdateAnamnesisTemplateRequest::rules()`,
     * which needs the same value list but with `required_with:questions`
     * instead of `required`. Deliberately untyped (no `const string`) —
     * typed class constants are a PHP 8.3 feature, unsupported on the
     * project's PHP 8.2 minimum target (see `CLAUDE.md` Abschnitt 4.1).
     *
     * `multiselect` is intentionally absent: it was listed in the DB enum
     * but never implemented anywhere in the stack (see proposal.md).
     */
    public const QUESTION_TYPES = 'text,textarea,select,checkbox,radio,file';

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
            'questions.*.questionType' => ['required', 'string', 'in:'.self::QUESTION_TYPES],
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
