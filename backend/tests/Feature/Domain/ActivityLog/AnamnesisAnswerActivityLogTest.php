<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\AnamnesisAnswer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'anamnesis-answer');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine anamnesis-answer angelegt wird', function () {
    $answer = AnamnesisAnswer::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => AnamnesisAnswer::class,
        'subject_id' => $answer->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisAnswer::class)
        ->where('subject_id', $answer->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine anamnesis-answer geändert wird', function () {
    $answer = AnamnesisAnswer::factory()->create(['answer_value' => 'Alte Antwort']);

    $answer->update(['answer_value' => 'Neue Antwort']);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisAnswer::class)
        ->where('subject_id', $answer->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('answer_value', 'Neue Antwort');
    expect($changes)->not->toHaveKey('question_id');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine anamnesis-answer gelöscht wird', function () {
    $answer = AnamnesisAnswer::factory()->create();
    $answerId = $answer->id;

    $answer->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => AnamnesisAnswer::class,
        'subject_id' => $answerId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisAnswer::class)
        ->where('subject_id', $answerId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
