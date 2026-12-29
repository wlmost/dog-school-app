<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDogAttachmentRequest;
use App\Http\Resources\DogAttachmentResource;
use App\Models\Dog;
use App\Models\DogAttachment;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dog Attachment Controller
 *
 * Handles media uploads (images, videos, documents) attached directly to a
 * dog, independent of any single training session. Sister controller to
 * TrainingAttachmentController — see design.md "Entscheidung 1" for why
 * the two attachment stacks are deliberately kept separate rather than
 * sharing a polymorphic model/controller.
 */
class DogAttachmentController extends Controller
{
    use AuthorizesRequests;

    /**
     * Allowed file extensions, identical to the extensions accepted by
     * StoreDogAttachmentRequest's "mimes" rule.
     *
     * @var array<int, string>
     */
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'mp4', 'mov', 'avi', 'pdf', 'doc', 'docx'];

    /**
     * Store a newly uploaded attachment for the given dog.
     */
    public function store(StoreDogAttachmentRequest $request, Dog $dog): JsonResponse
    {
        $this->authorize('create', DogAttachment::class);

        $file = $request->file('file');
        $fileType = $this->getFileTypeFromMime($file->getMimeType());
        $originalName = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            abort(422, 'Invalid file extension');
        }

        $filename = 'dog_'.$dog->id.'_'.Str::uuid().'.'.$extension;
        $path = $file->storeAs('dog-attachments/'.$dog->id, $filename, 'public');

        $attachment = DogAttachment::create([
            'dog_id' => $dog->id,
            'file_type' => $fileType,
            'file_path' => $path,
            'file_name' => $originalName,
            'uploaded_at' => now(),
        ]);

        return (new DogAttachmentResource($attachment))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Download the specified attachment.
     */
    public function download(DogAttachment $dogAttachment): StreamedResponse
    {
        $this->authorize('view', $dogAttachment->dog);

        if (! Storage::disk('public')->exists($dogAttachment->file_path)) {
            abort(404, 'File not found');
        }

        return Storage::disk('public')->download(
            $dogAttachment->file_path,
            $dogAttachment->file_name
        );
    }

    /**
     * Remove the specified attachment.
     */
    public function destroy(DogAttachment $dogAttachment): JsonResponse
    {
        $this->authorize('delete', $dogAttachment);

        if (Storage::disk('public')->exists($dogAttachment->file_path)) {
            Storage::disk('public')->delete($dogAttachment->file_path);
        }

        $dogAttachment->delete();

        return response()->json(null, 204);
    }

    /**
     * Get file type from MIME type, identical to
     * TrainingAttachmentController::getFileTypeFromMime().
     */
    private function getFileTypeFromMime(string $mimeType): string
    {
        if (str_starts_with($mimeType, 'image/')) {
            return 'image';
        }

        if (str_starts_with($mimeType, 'video/')) {
            return 'video';
        }

        return 'document';
    }
}
