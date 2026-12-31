<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);
uses()->group('feature', 'activity-log');

// `created_at` ist bewusst NICHT in `ActivityLog::$fillable` enthalten
// (siehe task-T01.notes.md) — ein mass-assignment-Versuch über
// `factory()->create(['created_at' => ...])` würde den Wert daher
// stillschweigend verwerfen (Model::fill() ignoriert nicht-fillable
// Schlüssel ohne `preventsSilentlyDiscardingAttributes()`). Der
// gewünschte Zeitpunkt wird deshalb per `forceFill()->save()` nach dem
// Anlegen gesetzt — identisch zum bestehenden Muster in
// `tests/Feature/Api/DogApiTest.php` und
// `tests/Feature/Domain/AnnouncementModelTest.php`.

it('entfernt activity-log-einträge die älter als die retention-frist sind', function () {
    $retentionDays = (int) config('activitylog.retention_days');

    $old = ActivityLog::factory()->create();
    $old->forceFill(['created_at' => now()->subDays($retentionDays + 1)])->save();

    $recent = ActivityLog::factory()->create();
    $recent->forceFill(['created_at' => now()->subDays($retentionDays - 1)])->save();

    Artisan::call('model:prune', ['--model' => 'App\\Models\\ActivityLog']);

    $this->assertDatabaseMissing('activity_logs', ['id' => $old->id]);
    $this->assertDatabaseHas('activity_logs', ['id' => $recent->id]);
});

it('entfernt einen eintrag der exakt auf der retention-grenze liegt', function () {
    $retentionDays = (int) config('activitylog.retention_days');

    $onBoundary = ActivityLog::factory()->create();
    $onBoundary->forceFill(['created_at' => now()->subDays($retentionDays)])->save();

    Artisan::call('model:prune', ['--model' => 'App\\Models\\ActivityLog']);

    $this->assertDatabaseMissing('activity_logs', ['id' => $onBoundary->id]);
});

it('listet den neuen scheduler-eintrag für model-prune auf activitylog auf', function () {
    Artisan::call('schedule:list');

    expect(Artisan::output())->toContain('model:prune');
});
