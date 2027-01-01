<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\DogDeletionRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'dog-deletion-request');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine dog-deletion-request angelegt wird', function () {
    $request = DogDeletionRequest::factory()->pending()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => DogDeletionRequest::class,
        'subject_id' => $request->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', DogDeletionRequest::class)
        ->where('subject_id', $request->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine dog-deletion-request geändert wird', function () {
    $request = DogDeletionRequest::factory()->pending()->create(['dog_name' => 'Bello']);

    $request->update(['dog_name' => 'Bello II']);

    $entries = ActivityLog::query()
        ->where('subject_type', DogDeletionRequest::class)
        ->where('subject_id', $request->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('dog_name', 'Bello II');
    expect($changes)->not->toHaveKey('customer_id');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine dog-deletion-request gelöscht wird', function () {
    $request = DogDeletionRequest::factory()->pending()->create();
    $requestId = $request->id;

    $request->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => DogDeletionRequest::class,
        'subject_id' => $requestId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', DogDeletionRequest::class)
        ->where('subject_id', $requestId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('protokolliert eine statusänderung von pending zu approved unredigiert im changes-feld', function () {
    $request = DogDeletionRequest::factory()->pending()->create();

    $request->update(['status' => 'approved']);

    $entries = ActivityLog::query()
        ->where('subject_type', DogDeletionRequest::class)
        ->where('subject_id', $request->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);
    expect($entries->first()->changes)->toHaveKey('status', 'approved');
});

it('protokolliert eine statusänderung von pending zu rejected unredigiert im changes-feld', function () {
    $request = DogDeletionRequest::factory()->pending()->create();

    $request->update(['status' => 'rejected']);

    $entries = ActivityLog::query()
        ->where('subject_type', DogDeletionRequest::class)
        ->where('subject_id', $request->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);
    expect($entries->first()->changes)->toHaveKey('status', 'rejected');
});
