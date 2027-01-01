<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\TrainingLog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'training-log');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein training-log angelegt wird', function () {
    $trainingLog = TrainingLog::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => TrainingLog::class,
        'subject_id' => $trainingLog->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', TrainingLog::class)
        ->where('subject_id', $trainingLog->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein training-log geändert wird', function () {
    $trainingLog = TrainingLog::factory()->create(['homework' => 'Sitz täglich üben']);

    $trainingLog->update(['homework' => 'Leinenführigkeit im Park üben']);

    $entries = ActivityLog::query()
        ->where('subject_type', TrainingLog::class)
        ->where('subject_id', $trainingLog->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('homework', 'Leinenführigkeit im Park üben');
    expect($changes)->not->toHaveKey('progress_notes');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein training-log gelöscht wird', function () {
    $trainingLog = TrainingLog::factory()->create();
    $trainingLogId = $trainingLog->id;

    $trainingLog->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => TrainingLog::class,
        'subject_id' => $trainingLogId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', TrainingLog::class)
        ->where('subject_id', $trainingLogId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('speichert progress_notes und behavior_notes unredigiert im changes-feld wenn ein training-log mit fachlichen notizen angelegt wird', function () {
    $trainingLog = TrainingLog::factory()->create([
        'progress_notes' => 'Bello reagiert zuverlässig auf das Rückruf-Signal.',
        'behavior_notes' => 'Zeigt leichte Unsicherheit gegenüber anderen Hunden im Park.',
    ]);

    $entry = ActivityLog::query()
        ->where('subject_type', TrainingLog::class)
        ->where('subject_id', $trainingLog->id)
        ->where('action', ActivityAction::Created->value)
        ->firstOrFail();

    expect($entry->changes)->toHaveKey('progress_notes', 'Bello reagiert zuverlässig auf das Rückruf-Signal.');
    expect($entry->changes)->toHaveKey('behavior_notes', 'Zeigt leichte Unsicherheit gegenüber anderen Hunden im Park.');
});
