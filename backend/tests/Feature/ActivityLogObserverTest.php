<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Booking;
use App\Models\Course;
use App\Models\CourseRun;
use App\Models\Customer;
use App\Models\Dog;
use App\Models\Invoice;
use App\Models\InvoiceDunning;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vaccination;
use App\Observers\ActivityLogObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('feature', 'activity-log');

// Dieser Test registriert den Observer innerhalb der einzelnen Tests
// testweise auf `Setting` — ein schreibarmes, für diesen rein auf
// Eloquent-Events gerichteten Test unkritisches Model, das auch nach
// `instrument-core-activity-log` weiterhin NICHT über
// `config('activitylog.observed_models')` beobachtet wird (siehe
// `instrument-remaining-activity-log/design.md`, Abschnitt "Bewusst
// ausgeschlossen: `Setting`").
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
    // `Announcement` gehört zu den 14 verbleibenden Models aus
    // `instrument-remaining-activity-log` und ist damit (Stand
    // `instrument-core-activity-log`) weiterhin nicht in
    // `config('activitylog.observed_models')` gelistet.
    Announcement::factory()->create();

    $this->assertDatabaseCount('activity_logs', 0);
});

it('listet in observed_models genau die 11 models aus instrument-core-activity-log', function () {
    expect(config('activitylog.observed_models'))->toBe([
        Booking::class,
        Course::class,
        CourseRun::class,
        Customer::class,
        Dog::class,
        Invoice::class,
        InvoiceDunning::class,
        InvoiceItem::class,
        Payment::class,
        User::class,
        Vaccination::class,
    ]);
});
