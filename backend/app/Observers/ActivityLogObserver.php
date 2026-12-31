<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ActivityAction;
use App\Services\ActivityLogRecorder;
use Illuminate\Database\Eloquent\Model;

/**
 * ActivityLogObserver
 *
 * Generic Eloquent observer registered for every model class listed in
 * `config('activitylog.observed_models')` (see
 * `openspec/changes/add-activity-log-infrastructure/design.md`
 * Decision D1 — registration happens in a loop in
 * `AppServiceProvider::boot()`, not per-model). Delegates every event
 * to `App\Services\ActivityLogRecorder::recordModelChange()`.
 *
 * All five Eloquent lifecycle events are implemented upfront (not
 * added on demand): only `Dog`/`User` use `SoftDeletes` and therefore
 * ever fire `restored()`/`forceDeleted()`, but implementing all five
 * now costs nothing and means a future observed model never silently
 * misses an event.
 */
class ActivityLogObserver
{
    public function __construct(private readonly ActivityLogRecorder $recorder) {}

    public function created(Model $model): void
    {
        $this->recorder->recordModelChange($model, ActivityAction::Created, $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        $this->recorder->recordModelChange($model, ActivityAction::Updated, $model->getChanges());
    }

    public function deleted(Model $model): void
    {
        $this->recorder->recordModelChange($model, ActivityAction::Deleted);
    }

    public function restored(Model $model): void
    {
        $this->recorder->recordModelChange($model, ActivityAction::Restored);
    }

    public function forceDeleted(Model $model): void
    {
        $this->recorder->recordModelChange($model, ActivityAction::ForceDeleted);
    }
}
