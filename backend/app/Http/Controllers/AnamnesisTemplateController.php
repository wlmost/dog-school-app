<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\AnamnesisTemplateImportException;
use App\Helpers\DatabaseHelper;
use App\Http\Requests\ImportAnamnesisTemplateRequest;
use App\Http\Requests\StoreAnamnesisTemplateRequest;
use App\Http\Requests\SyncAnamnesisTemplateSharesRequest;
use App\Http\Requests\UpdateAnamnesisTemplateRequest;
use App\Http\Resources\AnamnesisQuestionResource;
use App\Http\Resources\AnamnesisTemplateResource;
use App\Models\AnamnesisTemplate;
use App\Models\User;
use App\Services\AnamnesisTemplateImportParser;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class AnamnesisTemplateController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly AnamnesisTemplateImportParser $importParser) {}

    /**
     * Display a listing of anamnesis templates.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AnamnesisTemplate::class);

        $query = AnamnesisTemplate::query()->with(['trainer'])->withCount('questions');

        // Role-based filtering
        $user = $request->user();
        if ($user->isTrainer()) {
            // Trainer sees default templates, their own templates, and
            // templates shared with them. The relation itself is
            // deliberately not eager-loaded here (see `show()`) to avoid
            // an additional query per row.
            $query->where(function ($q) use ($user) {
                $q->where('is_default', true)
                    ->orWhere('trainer_id', $user->id)
                    ->orWhereHas('sharedWithTrainers', fn ($sq) => $sq->where('users.id', $user->id));
            });
        } elseif ($user->isCustomer()) {
            // Customers only see default templates (for information)
            $query->where('is_default', true);
        }
        // Admin sees all

        // Filter by trainer (Admin only)
        if ($request->has('trainerId') && $user->isAdmin()) {
            $query->where('trainer_id', $request->input('trainerId'));
        }

        // Filter by default templates
        if ($request->boolean('isDefault')) {
            $query->where('is_default', true);
        }

        // Search by name
        if ($request->has('search')) {
            $query->where('name', DatabaseHelper::caseInsensitiveLike(), '%'.$request->input('search').'%');
        }

        // Order by name by default
        $query->orderBy('name');

        return AnamnesisTemplateResource::collection(
            $query->paginate($request->input('perPage', 15))
        );
    }

    /**
     * Store a newly created anamnesis template.
     */
    public function store(StoreAnamnesisTemplateRequest $request): JsonResponse
    {
        $this->authorize('create', AnamnesisTemplate::class);

        $template = $this->createTemplateWithQuestions($request->validatedSnakeCase(), $request->user());
        $template->load(['trainer', 'questions', 'sharedWithTrainers']);

        return (new AnamnesisTemplateResource($template))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Import a newly created anamnesis template from an uploaded JSON file.
     *
     * Reuses the same creation pipeline as `store()` via
     * `createTemplateWithQuestions()` — the only difference is where the
     * validated payload comes from (an uploaded file instead of a JSON
     * request body). The file itself is never persisted to disk (see
     * `design.md` Teil A, Entscheidung 3).
     */
    public function import(ImportAnamnesisTemplateRequest $request): JsonResponse
    {
        $this->authorize('create', AnamnesisTemplate::class);

        try {
            $data = $this->importParser->parse($request->file('file'));
        } catch (AnamnesisTemplateImportException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $template = $this->createTemplateWithQuestions($data, $request->user());
        $template->load(['trainer', 'questions', 'sharedWithTrainers']);

        return (new AnamnesisTemplateResource($template))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Create a template and its questions, deriving `trainer_id`/`is_default`
     * exclusively from the authenticated user's role — never from
     * `$data` (which may originate from a request body or a JSON import
     * and must not be trusted for these two fields). Shared by `store()`
     * and `import()` (see `design.md` Teil A, Entscheidung 6).
     *
     * @param  array<string, mixed>  $data  attributes plus an optional
     *                                      `questions` array, as produced
     *                                      by `AnamnesisTemplatePayload::mapToAttributes()`
     */
    private function createTemplateWithQuestions(array $data, User $user): AnamnesisTemplate
    {
        $data['trainer_id'] = $user->isAdmin() ? null : $user->id;
        $data['is_default'] = $user->isAdmin();

        $questions = $data['questions'] ?? [];
        unset($data['questions']);

        return DB::transaction(function () use ($data, $questions) {
            $template = AnamnesisTemplate::create($data);

            foreach ($questions as $questionData) {
                $template->questions()->create($questionData);
            }

            return $template;
        });
    }

    /**
     * Display the specified anamnesis template.
     */
    public function show(AnamnesisTemplate $anamnesisTemplate): AnamnesisTemplateResource
    {
        $this->authorize('view', $anamnesisTemplate);

        $anamnesisTemplate->load(['trainer', 'questions', 'responses', 'sharedWithTrainers']);

        return new AnamnesisTemplateResource($anamnesisTemplate);
    }

    /**
     * Update the specified anamnesis template.
     */
    public function update(
        UpdateAnamnesisTemplateRequest $request,
        AnamnesisTemplate $anamnesisTemplate
    ): AnamnesisTemplateResource {
        $this->authorize('update', $anamnesisTemplate);

        $data = $request->validatedSnakeCase();
        $questions = $data['questions'] ?? null;
        unset($data['questions']);

        DB::transaction(function () use ($anamnesisTemplate, $data, $questions) {
            $anamnesisTemplate->update($data);

            if ($questions !== null) {
                $this->syncQuestions($anamnesisTemplate, $questions);
            }
        });

        $anamnesisTemplate->load(['trainer', 'questions', 'sharedWithTrainers']);

        return new AnamnesisTemplateResource($anamnesisTemplate);
    }

    /**
     * Synchronize a template's questions with the incoming payload by id.
     *
     * Questions with an `id` are updated in place, questions without an
     * `id` are created as new. Existing questions whose `id` is missing
     * from the payload are deleted, unless they already have answers —
     * those are kept to avoid cascading away recorded customer answers
     * (see `anamnesis_answers.question_id` foreign key `onDelete('cascade')`).
     *
     * @param  array<int, array<string, mixed>>  $questions
     */
    private function syncQuestions(AnamnesisTemplate $template, array $questions): void
    {
        $existingIds = $template->questions()->pluck('id')->all();
        $incomingIds = array_values(array_filter(array_column($questions, 'id')));

        $unknownIds = array_diff($incomingIds, $existingIds);
        abort_if($unknownIds !== [], 422, 'One or more question ids do not belong to this template.');

        foreach ($questions as $questionData) {
            $id = $questionData['id'] ?? null;
            unset($questionData['id']);

            if ($id) {
                $template->questions()->whereKey($id)->update($questionData);
            } else {
                $template->questions()->create($questionData);
            }
        }

        $toDelete = array_diff($existingIds, $incomingIds);
        if ($toDelete !== []) {
            $template->questions()
                ->whereKey($toDelete)
                ->whereDoesntHave('answers')
                ->delete();
        }
    }

    /**
     * Replace the complete set of trainers an anamnesis template is shared
     * with.
     *
     * Sharing reuses the `update` ability (see
     * `AnamnesisTemplatePolicy::update()`): only the owning trainer, or an
     * admin for their own default templates, may change the share set.
     * Since default templates are already visible to every trainer, they
     * cannot be targeted for sharing (see `design.md` Teil B, Non-Goals).
     */
    public function syncShares(
        SyncAnamnesisTemplateSharesRequest $request,
        AnamnesisTemplate $anamnesisTemplate
    ): AnamnesisTemplateResource {
        $this->authorize('update', $anamnesisTemplate);

        abort_if(
            $anamnesisTemplate->is_default,
            422,
            'Standard-Vorlagen können nicht gezielt freigegeben werden.'
        );

        $anamnesisTemplate->sharedWithTrainers()->sync($request->trainerIds());
        $anamnesisTemplate->load(['trainer', 'sharedWithTrainers']);

        return new AnamnesisTemplateResource($anamnesisTemplate);
    }

    /**
     * Remove the specified anamnesis template.
     */
    public function destroy(AnamnesisTemplate $anamnesisTemplate): JsonResponse
    {
        $this->authorize('delete', $anamnesisTemplate);

        // Prevent deletion if template has responses
        if ($anamnesisTemplate->responses()->exists()) {
            return response()->json([
                'message' => 'Cannot delete template with existing responses.',
            ], 422);
        }

        $anamnesisTemplate->delete();

        return response()->json(null, 204);
    }

    /**
     * Get all questions for a template.
     */
    public function questions(AnamnesisTemplate $anamnesisTemplate): AnonymousResourceCollection
    {
        $this->authorize('view', $anamnesisTemplate);

        $questions = $anamnesisTemplate->questions()
            ->orderBy('order')
            ->get();

        return AnamnesisQuestionResource::collection($questions);
    }
}
