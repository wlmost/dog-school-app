<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DogAttachment;
use App\Models\User;

class DogAttachmentPolicy
{
    /**
     * Determine whether the user can create dog attachments.
     */
    public function create(User $user): bool
    {
        return $user->isAdminOrTrainer();
    }

    /**
     * Determine whether the user can delete the dog attachment.
     *
     * Deliberately without uploader-ownership check: per explicit user
     * decision, every trainer and admin may delete any dog attachment,
     * regardless of who originally uploaded it (unlike
     * TrainingAttachmentPolicy::delete()).
     */
    public function delete(User $user, DogAttachment $dogAttachment): bool
    {
        return $user->isAdminOrTrainer();
    }
}
