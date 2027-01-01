<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'course');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein course angelegt wird', function () {
    $course = Course::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Course::class,
        'subject_id' => $course->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Course::class)
        ->where('subject_id', $course->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein course geändert wird', function () {
    $course = Course::factory()->create(['name' => 'Welpenkurs', 'description' => 'Ein Kurs für Welpen']);

    $course->update(['name' => 'Basiskurs']);

    $entries = ActivityLog::query()
        ->where('subject_type', Course::class)
        ->where('subject_id', $course->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('name', 'Basiskurs');
    expect($changes)->not->toHaveKey('description');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein course gelöscht wird', function () {
    $course = Course::factory()->create();
    $courseId = $course->id;

    $course->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Course::class,
        'subject_id' => $courseId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Course::class)
        ->where('subject_id', $courseId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
