<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\TrainingSession;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'training-session');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine training-session angelegt wird', function () {
    $trainingSession = TrainingSession::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => TrainingSession::class,
        'subject_id' => $trainingSession->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', TrainingSession::class)
        ->where('subject_id', $trainingSession->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine training-session geändert wird', function () {
    $trainingSession = TrainingSession::factory()->create(['location' => 'Training Field A']);

    $trainingSession->update(['location' => 'Indoor Arena']);

    $entries = ActivityLog::query()
        ->where('subject_type', TrainingSession::class)
        ->where('subject_id', $trainingSession->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('location', 'Indoor Arena');
    expect($changes)->not->toHaveKey('status');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine training-session gelöscht wird', function () {
    $trainingSession = TrainingSession::factory()->create();
    $trainingSessionId = $trainingSession->id;

    $trainingSession->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => TrainingSession::class,
        'subject_id' => $trainingSessionId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', TrainingSession::class)
        ->where('subject_id', $trainingSessionId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
