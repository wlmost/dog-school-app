<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Vaccination;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'vaccination');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine vaccination angelegt wird', function () {
    $vaccination = Vaccination::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Vaccination::class,
        'subject_id' => $vaccination->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Vaccination::class)
        ->where('subject_id', $vaccination->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine vaccination geändert wird', function () {
    $vaccination = Vaccination::factory()->create([
        'vaccination_type' => 'Rabies',
        'veterinarian' => 'Dr. Ursprünglich',
    ]);

    $vaccination->update(['veterinarian' => 'Dr. Neu']);

    $entries = ActivityLog::query()
        ->where('subject_type', Vaccination::class)
        ->where('subject_id', $vaccination->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('veterinarian', 'Dr. Neu');
    expect($changes)->not->toHaveKey('vaccination_type');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine vaccination gelöscht wird', function () {
    $vaccination = Vaccination::factory()->create();
    $vaccinationId = $vaccination->id;

    $vaccination->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Vaccination::class,
        'subject_id' => $vaccinationId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Vaccination::class)
        ->where('subject_id', $vaccinationId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
