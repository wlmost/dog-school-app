<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);
uses()->group('api', 'activity-log');

it('erzeugt genau einen activity-log-eintrag mit outcome success bei erfolgreichem login', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => Hash::make('Password123!'),
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'test@example.com',
        'password' => 'Password123!',
    ])->assertStatus(200);

    // Nur der `login`-Eintrag zählt hier: Das `User::factory()->create()`
    // oben erzeugt seit `instrument-core-activity-log` zusätzlich einen
    // `created`-Eintrag (User ist jetzt ein beobachtetes Model) - das ist
    // gewollte Instrumentierung, kein Bestandteil dieses Testfalls.
    expect(DB::table('activity_logs')->where('action', ActivityAction::Login->value)->count())->toBe(1);
    $this->assertDatabaseHas('activity_logs', [
        'action' => ActivityAction::Login->value,
        'outcome' => ActivityOutcome::Success->value,
        'user_id' => $user->id,
    ]);
});

it('erzeugt genau einen activity-log-eintrag mit outcome failure bei falschem passwort', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => Hash::make('Password123!'),
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'test@example.com',
        'password' => 'FalschesPasswort1!',
    ])->assertStatus(422);

    // Siehe Kommentar im vorherigen Testfall: `User::factory()->create()`
    // erzeugt seit `instrument-core-activity-log` zusätzlich einen
    // `created`-Eintrag.
    expect(DB::table('activity_logs')->where('action', ActivityAction::Login->value)->count())->toBe(1);
    $this->assertDatabaseHas('activity_logs', [
        'action' => ActivityAction::Login->value,
        'outcome' => ActivityOutcome::Failure->value,
        'user_id' => $user->id,
    ]);
});

it('speichert weder das eingegebene klartext-passwort noch den passwort-hash im activity-log-eintrag bei falschem passwort', function () {
    $correctPasswordHash = Hash::make('Password123!');
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => $correctPasswordHash,
    ]);
    $attemptedPassword = 'FalschesPasswort1!';

    $this->postJson('/api/v1/auth/login', [
        'email' => 'test@example.com',
        'password' => $attemptedPassword,
    ])->assertStatus(422);

    $row = DB::table('activity_logs')->first();

    expect($row)->not->toBeNull();

    $serializedRow = (string) json_encode($row);

    expect($serializedRow)->not->toContain($attemptedPassword);
    expect($serializedRow)->not->toContain('Password123!');
    expect($serializedRow)->not->toContain($correctPasswordHash);
    expect($serializedRow)->not->toContain($user->password);
});

it('erzeugt einen activity-log-eintrag mit actor_label der versuchten e-mail bei unbekannter e-mail', function () {
    $this->postJson('/api/v1/auth/login', [
        'email' => 'unbekannt@example.com',
        'password' => 'Password123!',
    ])->assertStatus(422);

    $this->assertDatabaseCount('activity_logs', 1);
    $this->assertDatabaseHas('activity_logs', [
        'action' => ActivityAction::Login->value,
        'outcome' => ActivityOutcome::Failure->value,
        'user_id' => null,
        'actor_label' => 'unbekannt@example.com',
    ]);
});

it('erzeugt genau einen activity-log-eintrag mit action logout bei erfolgreicher abmeldung', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/auth/logout')
        ->assertStatus(200);

    // Siehe Kommentar im ersten Testfall dieser Datei: `User::factory()`
    // erzeugt seit `instrument-core-activity-log` zusätzlich einen
    // `created`-Eintrag.
    expect(DB::table('activity_logs')->where('action', ActivityAction::Logout->value)->count())->toBe(1);
    $this->assertDatabaseHas('activity_logs', [
        'action' => ActivityAction::Logout->value,
        'outcome' => ActivityOutcome::Success->value,
        'user_id' => $user->id,
    ]);
});

it('speichert kein passwort im activity-log bei login und logout', function () {
    $user = User::factory()->create([
        'email' => 'test@example.com',
        'password' => Hash::make('Password123!'),
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'test@example.com',
        'password' => 'Password123!',
    ]);

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/auth/logout');

    // Nur `login`/`logout`-Einträge zählen hier: `User::factory()->create()`
    // erzeugt seit `instrument-core-activity-log` zusätzlich einen
    // `created`-Eintrag (eigener Testfall in `UserActivityLogTest.php`).
    $rows = DB::table('activity_logs')
        ->whereIn('action', [ActivityAction::Login->value, ActivityAction::Logout->value])
        ->get();

    expect($rows)->toHaveCount(2);

    foreach ($rows as $row) {
        expect($row->changes)->toBeNull();
        expect((string) json_encode($row))->not->toContain('Password123!');
    }
});
