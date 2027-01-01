<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Dog;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'dog');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein hund angelegt wird', function () {
    $dog = Dog::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Dog::class,
        'subject_id' => $dog->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Dog::class)
        ->where('subject_id', $dog->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein hund geändert wird', function () {
    $dog = Dog::factory()->create(['name' => 'Bello', 'breed' => 'Labrador']);

    $dog->update(['name' => 'Rex']);

    $entries = ActivityLog::query()
        ->where('subject_type', Dog::class)
        ->where('subject_id', $dog->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('name', 'Rex');
    expect($changes)->not->toHaveKey('breed');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein hund soft-deleted wird', function () {
    $dog = Dog::factory()->create();
    $dogId = $dog->id;

    $dog->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Dog::class,
        'subject_id' => $dogId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Dog::class)
        ->where('subject_id', $dogId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action restored wenn ein gelöschter hund wiederhergestellt wird', function () {
    $dog = Dog::factory()->create();
    $dogId = $dog->id;
    $dog->delete();

    $dog->restore();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Dog::class,
        'subject_id' => $dogId,
        'action' => ActivityAction::Restored->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Dog::class)
        ->where('subject_id', $dogId)
        ->where('action', ActivityAction::Restored->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action force_deleted wenn ein hund endgültig gelöscht wird', function () {
    $dog = Dog::factory()->create();
    $dogId = $dog->id;

    $dog->forceDelete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Dog::class,
        'subject_id' => $dogId,
        'action' => ActivityAction::ForceDeleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Dog::class)
        ->where('subject_id', $dogId)
        ->where('action', ActivityAction::ForceDeleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
