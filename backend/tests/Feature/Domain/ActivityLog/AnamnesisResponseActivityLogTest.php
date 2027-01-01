<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\AnamnesisResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'anamnesis-response');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine anamnesis-response angelegt wird', function () {
    $response = AnamnesisResponse::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => AnamnesisResponse::class,
        'subject_id' => $response->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisResponse::class)
        ->where('subject_id', $response->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine anamnesis-response geändert wird', function () {
    $response = AnamnesisResponse::factory()->create(['completed_at' => null]);

    $response->update(['completed_at' => now()]);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisResponse::class)
        ->where('subject_id', $response->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('completed_at');
    expect($changes)->not->toHaveKey('template_id');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine anamnesis-response gelöscht wird', function () {
    $response = AnamnesisResponse::factory()->create();
    $responseId = $response->id;

    $response->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => AnamnesisResponse::class,
        'subject_id' => $responseId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisResponse::class)
        ->where('subject_id', $responseId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
