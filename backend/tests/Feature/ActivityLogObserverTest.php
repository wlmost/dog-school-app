<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\Dog;
use App\Models\Setting;
use App\Observers\ActivityLogObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('feature', 'activity-log');

// `config('activitylog.observed_models')` bleibt in diesem Change
// bewusst leer (siehe design.md Decision D1, tasks.md T03). Der
// Observer wird hier NICHT über die Produktionskonfiguration,
// sondern innerhalb der einzelnen Tests testweise auf `Setting`
// registriert — ein schreibarmes, für diesen rein auf
// Eloquent-Events gerichteten Test unkritisches Model.
beforeEach(function () {
    Setting::observe(ActivityLogObserver::class);
});

it('erzeugt einen activity-log-eintrag mit action created wenn ein beobachtetes model angelegt wird', function () {
    $setting = Setting::create([
        'key' => 'test.setting',
        'value' => 'foo',
        'type' => 'string',
        'group' => 'general',
    ]);

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => $setting->getMorphClass(),
        'subject_id' => $setting->id,
        'action' => ActivityAction::Created->value,
    ]);
});

it('erzeugt einen activity-log-eintrag mit action updated wenn ein beobachtetes model geändert wird', function () {
    $setting = Setting::create([
        'key' => 'test.setting',
        'value' => 'foo',
        'type' => 'string',
        'group' => 'general',
    ]);

    $setting->update(['value' => 'bar']);

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => $setting->getMorphClass(),
        'subject_id' => $setting->id,
        'action' => ActivityAction::Updated->value,
    ]);
});

it('erzeugt einen activity-log-eintrag mit action deleted wenn ein beobachtetes model gelöscht wird', function () {
    $setting = Setting::create([
        'key' => 'test.setting',
        'value' => 'foo',
        'type' => 'string',
        'group' => 'general',
    ]);

    $settingId = $setting->id;
    $setting->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => $setting->getMorphClass(),
        'subject_id' => $settingId,
        'action' => ActivityAction::Deleted->value,
    ]);
});

it('erzeugt einen activity-log-eintrag mit action restored wenn ein beobachtetes soft-delete-model wiederhergestellt wird', function () {
    // `Dog` ist eines von nur zwei Models mit `SoftDeletes` (siehe
    // design.md Kontext) und damit nötig, um `restored()` überhaupt
    // zu erreichen — `Setting` feuert dieses Event nie. Registrierung
    // auch hier nur testweise, nicht über die Produktionskonfiguration.
    Dog::observe(ActivityLogObserver::class);

    $dog = Dog::factory()->create();
    $dog->delete();
    $dog->restore();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => $dog->getMorphClass(),
        'subject_id' => $dog->id,
        'action' => ActivityAction::Restored->value,
    ]);
});

it('erzeugt einen activity-log-eintrag mit action force_deleted wenn ein beobachtetes model endgültig gelöscht wird', function () {
    Dog::observe(ActivityLogObserver::class);

    $dog = Dog::factory()->create();
    $dogId = $dog->id;
    $dog->forceDelete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => $dog->getMorphClass(),
        'subject_id' => $dogId,
        'action' => ActivityAction::ForceDeleted->value,
    ]);
});

it('erzeugt keinen activity-log-eintrag wenn ein nicht beobachtetes model angelegt wird', function () {
    Course::factory()->create();

    $this->assertDatabaseCount('activity_logs', 0);
});

it('hält config aktivitylog observed_models weiterhin leer', function () {
    expect(config('activitylog.observed_models'))->toBe([]);
});
