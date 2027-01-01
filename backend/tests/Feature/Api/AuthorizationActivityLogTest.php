<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);
uses()->group('api', 'activity-log');

it('erzeugt einen activity-log-eintrag wenn die can-admin-middleware eine anfrage ablehnt', function () {
    $trainer = User::factory()->trainer()->create();

    $response = $this->actingAs($trainer, 'sanctum')
        ->getJson('/api/v1/admin/announcements');

    $response->assertStatus(403);

    // Nur `authorization_denied`-Einträge zählen hier: `User::factory()`
    // erzeugt seit `instrument-core-activity-log` zusätzlich einen
    // `created`-Eintrag (User ist jetzt ein beobachtetes Model).
    expect(DB::table('activity_logs')->where('action', ActivityAction::AuthorizationDenied->value)->count())->toBe(1);
    $this->assertDatabaseHas('activity_logs', [
        'action' => ActivityAction::AuthorizationDenied->value,
        'outcome' => ActivityOutcome::Failure->value,
        'user_id' => $trainer->id,
    ]);

    $entry = ActivityLog::query()->where('action', ActivityAction::AuthorizationDenied->value)->latest('id')->first();
    expect($entry->route)->toContain('admin/announcements');
});

it('erzeugt einen activity-log-eintrag wenn ein explizites this-authorize eine anfrage ablehnt', function () {
    $customer = User::factory()->customer()->create();
    $invoice = Invoice::factory()->create(['status' => 'draft']);

    $response = $this->actingAs($customer, 'sanctum')
        ->deleteJson("/api/v1/invoices/{$invoice->id}");

    $response->assertStatus(403);

    // Nur `authorization_denied`-Einträge zählen hier: `User::factory()`
    // und das transitiv über `Invoice::factory()` erzeugte `Customer`
    // (inkl. dessen eigenem `User`) erzeugen seit
    // `instrument-core-activity-log` zusätzliche `created`-Einträge.
    expect(DB::table('activity_logs')->where('action', ActivityAction::AuthorizationDenied->value)->count())->toBe(1);
    $this->assertDatabaseHas('activity_logs', [
        'action' => ActivityAction::AuthorizationDenied->value,
        'outcome' => ActivityOutcome::Failure->value,
        'user_id' => $customer->id,
    ]);
});

it('ändert die http-403-antwort selbst nicht', function () {
    $trainer = User::factory()->trainer()->create();

    $response = $this->actingAs($trainer, 'sanctum')
        ->getJson('/api/v1/admin/announcements');

    // `report()` ist laut Laravel-Kern (Illuminate\Foundation\Exceptions\Handler::reportThrowable()
    // vs. render()) ein vom Rendering komplett getrennter Pfad — ein
    // reportable()-Callback kann die Response strukturell nicht
    // beeinflussen. Dieser Test deckt trotzdem die stabilen, für
    // bestehende Tests relevanten Teile der Antwort ab: Statuscode,
    // exakte Fehlermeldung und Exception-Klasse bleiben unverändert.
    // Ein echter Byte-für-Byte-Vergleich des kompletten Bodys ist in
    // dieser Umgebung nicht sinnvoll möglich, weil APP_DEBUG=true im
    // Testing-Env einen vollständigen Stacktrace mit Datei/Zeile in
    // die JSON-Antwort einbettet — dieser ändert sich bei jeder
    // unrelated Code-Änderung (siehe Test-Report).
    $response->assertStatus(403)
        ->assertJsonPath('message', 'This action is unauthorized.')
        ->assertJsonPath('exception', 'Symfony\\Component\\HttpKernel\\Exception\\AccessDeniedHttpException');

    expect(array_keys($response->json()))
        ->toBe(['message', 'exception', 'file', 'line', 'trace']);
});

it('schreibt bei einer abgelehnten autorisierung keinen zusätzlichen eintrag in den normalen log-kanal', function () {
    Log::spy();

    $trainer = User::factory()->trainer()->create();

    $this->actingAs($trainer, 'sanctum')
        ->getJson('/api/v1/admin/announcements')
        ->assertStatus(403);

    // `stopIgnoring(AuthorizationException::class)` in bootstrap/app.php
    // entfernt die Exception aus Laravels Default-"nicht melden"-Liste,
    // damit unser report()-Callback überhaupt erreicht wird. Ohne das
    // nachfolgende `->stop()` würde das zusätzlich jeden gewöhnlichen
    // 403 in den normalen Log-Kanal schreiben (Rauschen). Dieser Test
    // stellt sicher, dass genau das NICHT passiert.
    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('warning');
    Log::shouldNotHaveReceived('critical');
});
