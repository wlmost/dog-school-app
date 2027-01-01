<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\AnamnesisTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'anamnesis-template');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine anamnesis-template angelegt wird', function () {
    $template = AnamnesisTemplate::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => AnamnesisTemplate::class,
        'subject_id' => $template->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisTemplate::class)
        ->where('subject_id', $template->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine anamnesis-template geändert wird', function () {
    $template = AnamnesisTemplate::factory()->create(['name' => 'Alte Vorlage']);

    $template->update(['name' => 'Neue Vorlage']);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisTemplate::class)
        ->where('subject_id', $template->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('name', 'Neue Vorlage');
    expect($changes)->not->toHaveKey('description');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine anamnesis-template gelöscht wird', function () {
    $template = AnamnesisTemplate::factory()->create();
    $templateId = $template->id;

    $template->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => AnamnesisTemplate::class,
        'subject_id' => $templateId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', AnamnesisTemplate::class)
        ->where('subject_id', $templateId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
