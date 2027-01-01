<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\DogRegistrationRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'dog-registration-request');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine dog-registration-request angelegt wird', function () {
    $request = DogRegistrationRequest::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => DogRegistrationRequest::class,
        'subject_id' => $request->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', DogRegistrationRequest::class)
        ->where('subject_id', $request->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine dog-registration-request geändert wird', function () {
    $request = DogRegistrationRequest::factory()->create(['notes' => 'Erstantrag ohne Besonderheiten']);

    $request->update(['notes' => 'Nachtrag: Hund ist leinenaggressiv']);

    $entries = ActivityLog::query()
        ->where('subject_type', DogRegistrationRequest::class)
        ->where('subject_id', $request->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('notes', 'Nachtrag: Hund ist leinenaggressiv');
    expect($changes)->not->toHaveKey('breed');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine dog-registration-request gelöscht wird', function () {
    $request = DogRegistrationRequest::factory()->create();
    $requestId = $request->id;

    $request->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => DogRegistrationRequest::class,
        'subject_id' => $requestId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', DogRegistrationRequest::class)
        ->where('subject_id', $requestId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('protokolliert eine statusänderung von pending zu approved unredigiert im changes-feld', function () {
    $request = DogRegistrationRequest::factory()->create(['status' => 'pending']);

    $request->update(['status' => 'approved']);

    $entries = ActivityLog::query()
        ->where('subject_type', DogRegistrationRequest::class)
        ->where('subject_id', $request->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);
    expect($entries->first()->changes)->toHaveKey('status', 'approved');
});

it('erfasst im changes-feld alle gleichzeitig geänderten spalten wenn status, reviewed_by und reviewed_at in einem update-aufruf geändert werden', function () {
    $admin = User::factory()->admin()->create();
    $request = DogRegistrationRequest::factory()->create(['status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null]);
    $reviewedAt = now();

    $request->update([
        'status' => 'approved',
        'reviewed_by' => $admin->id,
        'reviewed_at' => $reviewedAt,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', DogRegistrationRequest::class)
        ->where('subject_id', $request->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('status', 'approved');
    expect($changes)->toHaveKey('reviewed_by', $admin->id);
    expect($changes)->toHaveKey('reviewed_at');
    expect($changes)->not->toHaveKey('breed');
});
