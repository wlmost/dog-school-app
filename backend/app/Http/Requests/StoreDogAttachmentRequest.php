<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Store Dog Attachment Request
 *
 * Validates uploads for dog media (images, videos, documents). Unlike
 * StoreTrainingAttachmentRequest, which enforces a single 50 MB limit for
 * all file types, each category here has its own maximum size — most
 * notably videos, which may be up to 512 MB ("best effort" on shared
 * hosting, see design.md "Shared-Hosting-Strategie"). A single static
 * `max:` rule cannot express that, so the base `mimes` rule only checks
 * the file type; withValidator() then enforces the category-specific
 * size limit once the actual MIME type is known.
 */
class StoreDogAttachmentRequest extends FormRequest
{
    /**
     * Maximum allowed file size per category, in kilobytes.
     *
     * @var array<string, int>
     */
    private const MAX_SIZE_KB = [
        'image' => 5120,
        'video' => 524288,
        'document' => 10240,
    ];

    /**
     * German, category-specific error message shown when a file exceeds
     * its category's size limit.
     *
     * @var array<string, string>
     */
    private const SIZE_ERROR_MESSAGES = [
        'image' => 'Bilder dürfen maximal 5 MB groß sein.',
        'video' => 'Videos dürfen maximal 512 MB groß sein.',
        'document' => 'Dokumente dürfen maximal 10 MB groß sein.',
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Authorization handled by policy in the controller.
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,gif,webp,mp4,mov,avi,pdf,doc,docx',
            ],
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $file = $this->file('file');

            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                return; // Base "file"/"mimes" rules already report the problem.
            }

            $category = $this->categoryFromMimeType($file->getMimeType());
            $maxSizeKb = self::MAX_SIZE_KB[$category];

            if ($file->getSize() > $maxSizeKb * 1024) {
                $validator->errors()->add('file', self::SIZE_ERROR_MESSAGES[$category]);
            }
        });
    }

    /**
     * Categorize a MIME type into image/video/document. Public so that
     * DogAttachmentController can reuse the same categorization instead of
     * duplicating it (see reviewer finding in task-T02.review.md).
     */
    public function categoryFromMimeType(string $mimeType): string
    {
        if (str_starts_with($mimeType, 'image/')) {
            return 'image';
        }

        if (str_starts_with($mimeType, 'video/')) {
            return 'video';
        }

        return 'document';
    }

    /**
     * Get custom error messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Eine Datei muss hochgeladen werden.',
            'file.file' => 'Die hochgeladene Datei ist ungültig.',
            'file.mimes' => 'Erlaubte Dateitypen: jpg, jpeg, png, gif, webp, mp4, mov, avi, pdf, doc, docx.',
        ];
    }
}
