<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AnamnesisTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Anamnesis Template Resource
 *
 * @mixin AnamnesisTemplate
 */
class AnamnesisTemplateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'trainerId' => $this->trainer_id,
            'name' => $this->name,
            'description' => $this->description,
            'isDefault' => $this->is_default,
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
            'trainer' => new UserResource($this->whenLoaded('trainer')),
            'questions' => AnamnesisQuestionResource::collection($this->whenLoaded('questions')),
            'questionsCount' => $this->resolveQuestionsCount(),
            'responsesCount' => $this->when(
                $this->relationLoaded('responses'),
                fn () => $this->responses->count()
            ),
            'sharedWithTrainerIds' => $this->when(
                $this->relationLoaded('sharedWithTrainers')
                    && ($request->user()->isAdmin() || $request->user()->id === $this->trainer_id),
                fn () => $this->sharedWithTrainers->pluck('id')->values()
            ),
        ];
    }

    /**
     * Resolve the number of questions belonging to this template.
     *
     * Prefers the eager-loaded `questions_count` (via `withCount()`, used by
     * `index()`) to avoid loading the full relation. Falls back to counting
     * an already loaded `questions` relation (used by `store()`/`show()`,
     * which load the full relation for the nested `questions` output anyway
     * and would otherwise trigger a redundant additional query).
     */
    private function resolveQuestionsCount(): ?int
    {
        if ($this->questions_count !== null) {
            return (int) $this->questions_count;
        }

        if ($this->relationLoaded('questions')) {
            return $this->questions->count();
        }

        return null;
    }
}
