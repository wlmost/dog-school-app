<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);
uses()->group('unit', 'activity-log');

it('persistiert einen activity-log-eintrag mit redigiertem passwort-feld bei recordModelChange', function () {
    $recorder = app(ActivityLogRecorder::class);
    $user = User::factory()->create();

    $this->actingAs($user);

    $recorder->recordModelChange($user, ActivityAction::Updated, [
        'first_name' => 'Neuer Name',
        'password' => 'hunter2-hash',
    ]);

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => $user->getMorphClass(),
        'subject_id' => $user->id,
        'action' => ActivityAction::Updated->value,
        'outcome' => ActivityOutcome::Success->value,
        'user_id' => $user->id,
    ]);

    $entry = ActivityLog::query()->latest('id')->first();
    expect($entry->changes['first_name'])->toBe('Neuer Name');
    expect($entry->changes['password'])->toBe('[REDACTED]');
});

it('persistiert einen activity-log-eintrag ohne subject bei recordSecurityEvent', function () {
    $recorder = app(ActivityLogRecorder::class);
    $user = User::factory()->create();
    $request = Request::create('/api/v1/auth/login', 'POST');

    $recorder->recordSecurityEvent(
        ActivityAction::Login,
        ActivityOutcome::Success,
        $request,
        $user->id,
        $user->email,
    );

    $this->assertDatabaseHas('activity_logs', [
        'action' => ActivityAction::Login->value,
        'outcome' => ActivityOutcome::Success->value,
        'user_id' => $user->id,
        'actor_label' => $user->email,
        'subject_type' => null,
        'subject_id' => null,
    ]);
});

it('nutzt die user- und actor-label-overrides wenn kein authentifizierter user vorhanden ist', function () {
    $recorder = app(ActivityLogRecorder::class);
    $request = Request::create('/api/v1/auth/login', 'POST');

    $recorder->recordSecurityEvent(
        ActivityAction::Login,
        ActivityOutcome::Failure,
        $request,
        null,
        'unbekannt@example.com',
    );

    $this->assertDatabaseHas('activity_logs', [
        'action' => ActivityAction::Login->value,
        'outcome' => ActivityOutcome::Failure->value,
        'user_id' => null,
        'actor_label' => 'unbekannt@example.com',
    ]);
});

it('wirft keine exception wenn das schreiben fehlschlägt und loggt stattdessen einen fehler', function () {
    ActivityLog::creating(function () {
        throw new RuntimeException('simulierter schreibfehler');
    });

    Log::shouldReceive('error')
        ->once()
        ->with('Activity-Log-Eintrag konnte nicht geschrieben werden', Mockery::type('array'));

    $recorder = app(ActivityLogRecorder::class);

    $recorder->recordSecurityEvent(ActivityAction::Login, ActivityOutcome::Success);

    expect(true)->toBeTrue();
});
