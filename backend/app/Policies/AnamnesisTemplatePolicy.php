<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AnamnesisTemplate;
use App\Models\User;

class AnamnesisTemplatePolicy
{
    /**
     * Determine whether the user can view any anamnesis templates.
     *
     * Every authenticated role may call the endpoint; row-level
     * visibility is enforced by the controller's own query filtering
     * (see `AnamnesisTemplateController::index()`), not by this policy.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the anamnesis template.
     */
    public function view(User $user, AnamnesisTemplate $anamnesisTemplate): bool
    {
        if ($user->isAdmin() || $anamnesisTemplate->is_default) {
            return true;
        }

        if ($user->isTrainer() && $anamnesisTemplate->trainer_id === $user->id) {
            return true;
        }

        return $user->isTrainer()
            && $anamnesisTemplate->sharedWithTrainers()->where('trainer_id', $user->id)->exists();
    }

    /**
     * Determine whether the user can create anamnesis templates.
     */
    public function create(User $user): bool
    {
        return $user->isAdminOrTrainer();
    }

    /**
     * Determine whether the user can update the anamnesis template.
     */
    public function update(User $user, AnamnesisTemplate $anamnesisTemplate): bool
    {
        if ($user->isAdmin()) {
            return $anamnesisTemplate->trainer_id === null; // nur eigene (Default-)Vorlagen des Admins
        }

        return $user->isTrainer() && $anamnesisTemplate->trainer_id === $user->id;
    }

    /**
     * Determine whether the user can delete the anamnesis template.
     */
    public function delete(User $user, AnamnesisTemplate $anamnesisTemplate): bool
    {
        return $this->update($user, $anamnesisTemplate); // identische Eigentümerschaftsregel
    }
}
