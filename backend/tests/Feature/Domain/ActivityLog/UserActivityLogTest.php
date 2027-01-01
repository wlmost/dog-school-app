<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'user');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein user angelegt wird', function () {
    $user = User::factory()->customer()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => User::class,
        'subject_id' => $user->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein user geändert wird', function () {
    $user = User::factory()->customer()->create(['first_name' => 'Anna', 'last_name' => 'Muster']);

    $user->update(['first_name' => 'Anja']);

    $entries = ActivityLog::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('first_name', 'Anja');
    expect($changes)->not->toHaveKey('last_name');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein user soft-deleted wird', function () {
    $user = User::factory()->customer()->create();
    $userId = $user->id;

    $user->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => User::class,
        'subject_id' => $userId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $userId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action restored wenn ein gelöschter user wiederhergestellt wird', function () {
    $user = User::factory()->customer()->create();
    $userId = $user->id;
    $user->delete();

    $user->restore();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => User::class,
        'subject_id' => $userId,
        'action' => ActivityAction::Restored->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $userId)
        ->where('action', ActivityAction::Restored->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action force_deleted wenn ein user endgültig gelöscht wird', function () {
    $user = User::factory()->customer()->create();
    $userId = $user->id;

    $user->forceDelete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => User::class,
        'subject_id' => $userId,
        'action' => ActivityAction::ForceDeleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $userId)
        ->where('action', ActivityAction::ForceDeleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('protokolliert eine rollenänderung von customer zu trainer unredigiert im changes-feld', function () {
    $user = User::factory()->customer()->create();

    $user->update(['role' => User::factory()->trainer()->make()->role]);

    $entries = ActivityLog::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('role', 'trainer');
});

it('redigiert eine passwort-änderung im changes-feld statt den gehashten wert zu speichern', function () {
    $user = User::factory()->customer()->create();

    $user->update(['password' => 'ein-neues-sicheres-passwort']);

    $entries = ActivityLog::query()
        ->where('subject_type', User::class)
        ->where('subject_id', $user->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('password', '[REDACTED]');
});
