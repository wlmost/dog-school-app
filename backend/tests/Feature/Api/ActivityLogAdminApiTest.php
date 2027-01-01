<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('api', 'activity-log');

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->trainer = User::factory()->trainer()->create();
    $this->customerUser = User::factory()->customer()->create();
});

it('liefert für admins eine paginierte, nach erstellungsdatum absteigend sortierte liste', function () {
    // `user_id` explizit gesetzt, damit die factory kein zusätzliches
    // `User`-Model erzeugt (das würde per `ActivityLogObserver` einen
    // weiteren, mit "jetzt" datierten Eintrag auslösen und die
    // Zeitstempel-Reihenfolge verfälschen).
    $older = ActivityLog::factory()->create(['user_id' => $this->admin->id, 'created_at' => now()->subDays(2)]);
    $newer = ActivityLog::factory()->create(['user_id' => $this->admin->id, 'created_at' => now()->subDay()]);

    $response = $this->actingAs($this->admin)
        ->getJson('/api/v1/admin/activity-logs')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [[
                'id', 'createdAt', 'user', 'actorLabel', 'action', 'outcome',
                'subjectType', 'subjectLabel', 'subjectId', 'changes',
                'ipAddress', 'userAgent', 'route',
            ]],
            'meta' => ['current_page', 'last_page', 'total', 'per_page'],
        ]);

    // Die Liste enthält daneben auch die Einträge, die das Anlegen der
    // drei Test-Nutzer in `beforeEach` selbst ausgelöst hat — deshalb
    // relative statt absolute Positionen prüfen.
    $ids = collect($response->json('data'))->pluck('id')->all();
    $newerIndex = array_search($newer->id, $ids, true);
    $olderIndex = array_search($older->id, $ids, true);

    expect($newerIndex)->not->toBeFalse()
        ->and($olderIndex)->not->toBeFalse()
        ->and($newerIndex)->toBeLessThan($olderIndex);
});

it('weist den zugriff auf die liste für trainer und kunde zurück', function () {
    $this->actingAs($this->trainer)
        ->getJson('/api/v1/admin/activity-logs')
        ->assertForbidden();

    $this->actingAs($this->customerUser)
        ->getJson('/api/v1/admin/activity-logs')
        ->assertForbidden();
});

it('weist den zugriff auf die filter-optionen für trainer und kunde zurück', function () {
    $this->actingAs($this->trainer)
        ->getJson('/api/v1/admin/activity-logs/filter-options')
        ->assertForbidden();

    $this->actingAs($this->customerUser)
        ->getJson('/api/v1/admin/activity-logs/filter-options')
        ->assertForbidden();
});

it('filtert die liste nach nutzer', function () {
    $matching = ActivityLog::factory()->create(['user_id' => $this->admin->id]);
    ActivityLog::factory()->create(['user_id' => $this->trainer->id]);

    $response = $this->actingAs($this->admin)
        ->getJson("/api/v1/admin/activity-logs?userId={$this->admin->id}")
        ->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$matching->id]);
});

it('filtert die liste nach aktion', function () {
    $matching = ActivityLog::factory()->forAction(ActivityAction::Login)->create();
    ActivityLog::factory()->forAction(ActivityAction::Logout)->create();

    $response = $this->actingAs($this->admin)
        ->getJson('/api/v1/admin/activity-logs?action=login')
        ->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$matching->id]);
});

it('filtert die liste nach erfolg/fehlschlag', function () {
    $matching = ActivityLog::factory()->failed()->create();
    ActivityLog::factory()->create(['outcome' => ActivityOutcome::Success]);

    $response = $this->actingAs($this->admin)
        ->getJson('/api/v1/admin/activity-logs?outcome=failure')
        ->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$matching->id]);
});

it('filtert die liste nach subjekt-typ', function () {
    // `user_id` explizit gesetzt, damit die factory kein zusätzliches
    // `User`-Model erzeugt (würde sonst selbst einen weiteren,
    // `subject_type => User`-Eintrag über den `ActivityLogObserver`
    // auslösen).
    $matching = ActivityLog::factory()->create([
        'user_id' => $this->admin->id,
        'subject_type' => Customer::class,
        'subject_id' => 999,
    ]);
    $nonMatching = ActivityLog::factory()->create([
        'user_id' => $this->admin->id,
        'subject_type' => User::class,
        'subject_id' => $this->trainer->id,
    ]);

    $response = $this->actingAs($this->admin)
        ->getJson('/api/v1/admin/activity-logs?subjectType='.urlencode(Customer::class))
        ->assertOk();

    // `beforeEach` legt selbst drei `User`-Datensätze an, die über den
    // Observer ebenfalls `subject_type => User`-Einträge erzeugen —
    // daher auf Enthaltensein statt auf die exakte Liste prüfen.
    $ids = collect($response->json('data'))->pluck('id')->all();
    expect($ids)->toContain($matching->id)
        ->and($ids)->not->toContain($nonMatching->id);
});

it('filtert die liste nach zeitraum', function () {
    $tooOld = ActivityLog::factory()->create(['created_at' => '2026-01-01 10:00:00']);
    $matching = ActivityLog::factory()->create(['created_at' => '2026-06-15 10:00:00']);
    $tooNew = ActivityLog::factory()->create(['created_at' => '2026-12-01 10:00:00']);

    $response = $this->actingAs($this->admin)
        ->getJson('/api/v1/admin/activity-logs?dateFrom=2026-06-01&dateTo=2026-06-30')
        ->assertOk();

    $ids = collect($response->json('data'))->pluck('id')->all();
    expect($ids)->toBe([$matching->id])
        ->and($ids)->not->toContain($tooOld->id)
        ->and($ids)->not->toContain($tooNew->id);
});

it('kombiniert mehrere filter gleichzeitig', function () {
    $matching = ActivityLog::factory()
        ->forAction(ActivityAction::Updated)
        ->create(['user_id' => $this->admin->id, 'outcome' => ActivityOutcome::Success]);

    ActivityLog::factory()
        ->forAction(ActivityAction::Updated)
        ->failed()
        ->create(['user_id' => $this->admin->id]);

    ActivityLog::factory()
        ->forAction(ActivityAction::Deleted)
        ->create(['user_id' => $this->admin->id, 'outcome' => ActivityOutcome::Success]);

    $response = $this->actingAs($this->admin)
        ->getJson("/api/v1/admin/activity-logs?userId={$this->admin->id}&action=updated&outcome=success")
        ->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$matching->id]);
});

it('liefert bei den filter-optionen nur tatsächlich vorkommende nutzer und subjekt-typen', function () {
    ActivityLog::factory()->create([
        'user_id' => $this->admin->id,
        'subject_type' => Customer::class,
        'subject_id' => 999,
    ]);
    ActivityLog::factory()->create(['user_id' => null, 'subject_type' => null, 'subject_id' => null]);

    $response = $this->actingAs($this->admin)
        ->getJson('/api/v1/admin/activity-logs/filter-options')
        ->assertOk();

    $userIds = collect($response->json('users'))->pluck('id')->all();
    $subjectTypes = collect($response->json('subjectTypes'))->pluck('value')->all();

    // `beforeEach` legt Admin/Trainer/Kunde selbst über `User::factory()`
    // an; deren `created`-Einträge tragen `subject_type => User`, aber
    // keinen `user_id` (kein authentifizierter Akteur zum Anlegezeitpunkt)
    // — daher auf Enthaltensein statt auf die exakte Liste prüfen.
    expect($userIds)->toContain($this->admin->id)
        ->and($userIds)->not->toContain($this->trainer->id)
        ->and($userIds)->not->toContain($this->customerUser->id)
        ->and($subjectTypes)->toContain(Customer::class)
        ->and($subjectTypes)->not->toContain(Booking::class);
});

it('gibt die bereits redaktierten changes unverändert zurück ohne erneute redaktion', function () {
    $activityLog = ActivityLog::factory()->create([
        'changes' => ['email' => 'neu@example.com', 'password' => '[REDACTED]'],
    ]);

    $response = $this->actingAs($this->admin)
        ->getJson('/api/v1/admin/activity-logs')
        ->assertOk();

    $entry = collect($response->json('data'))->firstWhere('id', $activityLog->id);

    expect($entry['changes'])->toBe(['email' => 'neu@example.com', 'password' => '[REDACTED]']);
});
