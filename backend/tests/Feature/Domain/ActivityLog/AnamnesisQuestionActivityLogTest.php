<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\AnamnesisQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'anamnesis-question');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine anamnesis-question angelegt wird', function () {
    $question = AnamnesisQuestion::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => AnamnesisQuestion::class,
        'subject_id' => $question->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisQuestion::class)
        ->where('subject_id', $question->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine anamnesis-question geändert wird', function () {
    $question = AnamnesisQuestion::factory()->create(['question_text' => 'Alte Frage?']);

    $question->update(['question_text' => 'Neue Frage?']);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisQuestion::class)
        ->where('subject_id', $question->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('question_text', 'Neue Frage?');
    expect($changes)->not->toHaveKey('question_type');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine anamnesis-question gelöscht wird', function () {
    $question = AnamnesisQuestion::factory()->create();
    $questionId = $question->id;

    $question->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => AnamnesisQuestion::class,
        'subject_id' => $questionId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisQuestion::class)
        ->where('subject_id', $questionId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
