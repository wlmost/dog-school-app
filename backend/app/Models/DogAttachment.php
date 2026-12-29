<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * DogAttachment Model
 *
 * Represents a file attachment (photo, video, document) belonging to a dog,
 * independent of any single training session. Unlike TrainingAttachment,
 * these media persist for the lifetime of the dog.
 *
 * @property int $id
 * @property int $dog_id
 * @property string $file_type
 * @property string $file_path
 * @property string $file_name
 * @property Carbon $uploaded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Dog $dog
 */
class DogAttachment extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'dog_id',
        'file_type',
        'file_path',
        'file_name',
        'uploaded_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'uploaded_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Get the dog this attachment belongs to.
     */
    public function dog(): BelongsTo
    {
        return $this->belongsTo(Dog::class);
    }

    /**
     * Check if the attachment is an image.
     */
    public function isImage(): bool
    {
        return $this->file_type === 'image';
    }

    /**
     * Check if the attachment is a video.
     */
    public function isVideo(): bool
    {
        return $this->file_type === 'video';
    }

    /**
     * Check if the attachment is a document.
     */
    public function isDocument(): bool
    {
        return $this->file_type === 'document';
    }

    /**
     * Scope a query to only include images.
     */
    public function scopeImages(Builder $query): Builder
    {
        return $query->where('file_type', 'image');
    }

    /**
     * Scope a query to only include videos.
     */
    public function scopeVideos(Builder $query): Builder
    {
        return $query->where('file_type', 'video');
    }

    /**
     * Scope a query to only include documents.
     */
    public function scopeDocuments(Builder $query): Builder
    {
        return $query->where('file_type', 'document');
    }
}
