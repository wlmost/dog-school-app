<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\CourseRun;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'course-run');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein course-run angelegt wird', function () {
    $courseRun = CourseRun::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => CourseRun::class,
        'subject_id' => $courseRun->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', CourseRun::class)
        ->where('subject_id', $courseRun->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein course-run geändert wird', function () {
    $courseRun = CourseRun::factory()->create(['status' => 'active']);

    $courseRun->update(['status' => CourseRun::factory()->completed()->make()->status]);

    $entries = ActivityLog::query()
        ->where('subject_type', CourseRun::class)
        ->where('subject_id', $courseRun->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('status', 'completed');
    expect($changes)->not->toHaveKey('start_date');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein course-run gelöscht wird', function () {
    $courseRun = CourseRun::factory()->create();
    $courseRunId = $courseRun->id;

    $courseRun->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => CourseRun::class,
        'subject_id' => $courseRunId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', CourseRun::class)
        ->where('subject_id', $courseRunId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
