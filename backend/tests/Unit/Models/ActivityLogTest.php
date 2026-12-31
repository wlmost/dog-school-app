<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);
uses()->group('unit', 'activity-log');

it('castet changes als array und action/outcome als enum-instanzen', function () {
    $activityLog = ActivityLog::factory()->forAction(ActivityAction::Updated)->create([
        'changes' => ['name' => 'Neuer Name'],
        'outcome' => ActivityOutcome::Success,
    ]);

    expect($activityLog->changes)->toBeArray();
    expect($activityLog->changes)->toBe(['name' => 'Neuer Name']);
    expect($activityLog->action)->toBeInstanceOf(ActivityAction::class);
    expect($activityLog->action)->toBe(ActivityAction::Updated);
    expect($activityLog->outcome)->toBeInstanceOf(ActivityOutcome::class);
    expect($activityLog->outcome)->toBe(ActivityOutcome::Success);
});

it('liefert den zugehörigen user über die user()-relation', function () {
    $user = User::factory()->create();
    $activityLog = ActivityLog::factory()->create(['user_id' => $user->id]);

    expect($activityLog->user->id)->toBe($user->id);
});

it('setzt user_id auf null statt den eintrag zu löschen wenn der referenzierte user gelöscht wird', function () {
    $user = User::factory()->create();
    $activityLog = ActivityLog::factory()->create(['user_id' => $user->id]);

    $user->forceDelete();

    $this->assertDatabaseHas('activity_logs', ['id' => $activityLog->id]);
    expect($activityLog->refresh()->user_id)->toBeNull();
});

it('setzt die outcome auf failure über den failed()-factory-state', function () {
    $activityLog = ActivityLog::factory()->failed()->create();

    expect($activityLog->outcome)->toBe(ActivityOutcome::Failure);
});
