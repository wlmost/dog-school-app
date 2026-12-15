<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\AnamnesisTemplatePayload;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAnamnesisTemplateRequest extends FormRequest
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
     * Builds on `AnamnesisTemplatePayload::rules()` but relaxes the
     * fields to the partial-update semantics this request supports: `name`
     * may be omitted (`sometimes` instead of `required`), nested question
     * fields are only required if a `questions` payload is sent at all
     * (`required_with:questions`), and each question may carry an `id` to
     * identify an existing question to update in place (new questions
     * omit it). The `questions` key itself needs no override here — the
     * base rule (`['array', 'max:100']`) has no `required`, so Laravel
     * already treats it as optional whenever the key is absent from the
     * request. Deliberately excludes `isDefault` — `is_default` is
     * immutable after creation (see
     * `AnamnesisTemplateController::createTemplateWithQuestions()`).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = AnamnesisTemplatePayload::rules();

        $rules['name'] = ['sometimes', 'string', 'max:255'];
        $rules['questions.*.id'] = ['sometimes', 'integer'];
        $rules['questions.*.questionText'] = ['required_with:questions', 'string'];
        $rules['questions.*.questionType'] = ['required_with:questions', 'string', 'in:text,textarea,select,multiselect,checkbox,radio,file'];

        return $rules;
    }

    /**
     * Get validated data with snake_case keys for database.
     *
     * Only includes keys that were actually present in the request, so a
     * partial `PUT` payload does not overwrite fields the client did not
     * send. Deliberately never sets `is_default` — it is no longer
     * accepted from the request body (see `rules()`).
     *
     * @return array<string, mixed>
     */
    public function validatedSnakeCase(): array
    {
        $validated = $this->validated();
        $data = [];

        if (isset($validated['name'])) {
            $data['name'] = $validated['name'];
        }

        if (array_key_exists('description', $validated)) {
            $data['description'] = $validated['description'];
        }

        if (array_key_exists('questions', $validated)) {
            $data['questions'] = array_map(function (array $question) {
                $mapped = AnamnesisTemplatePayload::mapQuestion($question);

                if (array_key_exists('id', $question)) {
                    $mapped['id'] = $question['id'];
                }

                return $mapped;
            }, $validated['questions']);
        }

        return $data;
    }
}
