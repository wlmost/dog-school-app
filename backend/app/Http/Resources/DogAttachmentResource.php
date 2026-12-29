<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DogAttachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Dog Attachment Resource
 *
 * @mixin DogAttachment
 */
class DogAttachmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'dogId' => $this->dog_id,
            'fileType' => $this->file_type,
            'filePath' => $this->file_path,
            'fileName' => $this->file_name,
            'uploadedAt' => $this->uploaded_at?->toISOString(),
            'url' => Storage::disk('public')->url($this->file_path),
            'downloadUrl' => route('dog-attachments.download', $this->id),
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
