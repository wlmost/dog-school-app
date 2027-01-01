<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Announcement;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'announcement');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine announcement angelegt wird', function () {
    $announcement = Announcement::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Announcement::class,
        'subject_id' => $announcement->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Announcement::class)
        ->where('subject_id', $announcement->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine announcement geändert wird', function () {
    $announcement = Announcement::factory()->create(['title' => 'Alter Titel']);

    $announcement->update(['title' => 'Neuer Titel']);

    $entries = ActivityLog::query()
        ->where('subject_type', Announcement::class)
        ->where('subject_id', $announcement->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('title', 'Neuer Titel');
    expect($changes)->not->toHaveKey('body');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine announcement gelöscht wird', function () {
    $announcement = Announcement::factory()->create();
    $announcementId = $announcement->id;

    $announcement->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Announcement::class,
        'subject_id' => $announcementId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Announcement::class)
        ->where('subject_id', $announcementId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
