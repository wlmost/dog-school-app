<?php

declare(strict_types=1);

use App\Models\AnamnesisTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);
uses()->group('api', 'anamnesis');

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->trainerA = User::factory()->trainer()->create();
    $this->trainerB = User::factory()->trainer()->create();
    $this->trainerC = User::factory()->trainer()->create();
    $this->customer = User::factory()->hasCustomer()->customer()->create();

    $this->template = AnamnesisTemplate::factory()->create([
        'trainer_id' => $this->trainerA->id,
        'is_default' => false,
    ]);
});

it('erlaubt dem eigentuemer-trainer das setzen von trainerids und persistiert die freigabe', function () {
    $response = $this->actingAs($this->trainerA)
        ->putJson("/api/v1/anamnesis-templates/{$this->template->id}/shares", [
            'trainerIds' => [$this->trainerB->id],
        ]);

    $response->assertOk();

    $this->assertDatabaseHas('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainerB->id,
    ]);

    expect($this->template->fresh()->sharedWithTrainers->pluck('id')->all())
        ->toBe([$this->trainerB->id]);
});

it('ersetzt bei einem erneuten aufruf den kompletten freigabe-satz', function () {
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id]);

    $response = $this->actingAs($this->trainerA)
        ->putJson("/api/v1/anamnesis-templates/{$this->template->id}/shares", [
            'trainerIds' => [$this->trainerC->id],
        ]);

    $response->assertOk();

    $this->assertDatabaseMissing('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainerB->id,
    ]);
    $this->assertDatabaseHas('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainerC->id,
    ]);

    expect($this->template->fresh()->sharedWithTrainers->pluck('id')->all())
        ->toBe([$this->trainerC->id]);
});

it('weist den sync-aufruf eines fremden trainers mit 403 zurueck', function () {
    $response = $this->actingAs($this->trainerB)
        ->putJson("/api/v1/anamnesis-templates/{$this->template->id}/shares", [
            'trainerIds' => [$this->trainerC->id],
        ]);

    $response->assertForbidden();

    $this->assertDatabaseMissing('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
    ]);
});

it('lehnt den sync-aufruf auf eine default-vorlage mit 422 ab', function () {
    $defaultTemplate = AnamnesisTemplate::factory()->default()->create([
        'trainer_id' => null,
    ]);

    $response = $this->actingAs($this->admin)
        ->putJson("/api/v1/anamnesis-templates/{$defaultTemplate->id}/shares", [
            'trainerIds' => [$this->trainerB->id],
        ]);

    $response->assertStatus(422);

    $this->assertDatabaseMissing('anamnesis_template_shares', [
        'anamnesis_template_id' => $defaultTemplate->id,
    ]);
});

it('lehnt trainerids mit einer customer- oder admin-id mit einem validierungsfehler ab', function () {
    $response = $this->actingAs($this->trainerA)
        ->putJson("/api/v1/anamnesis-templates/{$this->template->id}/shares", [
            'trainerIds' => [$this->customer->id],
        ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['trainerIds.0']);

    $response = $this->actingAs($this->trainerA)
        ->putJson("/api/v1/anamnesis-templates/{$this->template->id}/shares", [
            'trainerIds' => [$this->admin->id],
        ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['trainerIds.0']);

    $this->assertDatabaseMissing('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
    ]);
});

it('weist den sync-aufruf eines admins auf eine fremde trainer-vorlage mit 403 zurueck', function () {
    $response = $this->actingAs($this->admin)
        ->putJson("/api/v1/anamnesis-templates/{$this->template->id}/shares", [
            'trainerIds' => [$this->trainerB->id],
        ]);

    $response->assertForbidden();

    $this->assertDatabaseMissing('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
    ]);
});

it('entfernt alle bestehenden freigaben wenn trainerids als leeres array gesendet wird', function () {
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id, $this->trainerC->id]);

    $response = $this->actingAs($this->trainerA)
        ->putJson("/api/v1/anamnesis-templates/{$this->template->id}/shares", [
            'trainerIds' => [],
        ]);

    $response->assertOk();

    $this->assertDatabaseMissing('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
    ]);

    expect($this->template->fresh()->sharedWithTrainers)->toHaveCount(0);
});

it('lehnt den sync-aufruf ab wenn trainerids im body komplett fehlt', function () {
    $response = $this->actingAs($this->trainerA)
        ->putJson("/api/v1/anamnesis-templates/{$this->template->id}/shares", []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['trainerIds']);

    $this->assertDatabaseMissing('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
    ]);
});

it('erzeugt keine doppelten pivot-eintraege wenn dieselbe trainerid mehrfach gesendet wird', function () {
    $response = $this->actingAs($this->trainerA)
        ->putJson("/api/v1/anamnesis-templates/{$this->template->id}/shares", [
            'trainerIds' => [$this->trainerB->id, $this->trainerB->id],
        ]);

    $response->assertOk();

    $this->assertDatabaseCount('anamnesis_template_shares', 1);

    expect($this->template->fresh()->sharedWithTrainers->pluck('id')->all())
        ->toBe([$this->trainerB->id]);
});

it('erlaubt dem eigentuemer-trainer aktuell auch die freigabe an sich selbst', function () {
    // Dokumentiert den IST-Zustand: weder Validierung noch Controller
    // schliessen die eigene ID des Eigentuemer-Trainers aus. Laut
    // tasks.md/T11 soll das Frontend den eingeloggten Trainer aus der
    // Auswahlliste entfernen; das Backend hat dafuer keine explizite
    // Regel. Funktional harmlos (der Eigentuemer hat ohnehin immer
    // Zugriff ueber `trainer_id === $user->id` in der Policy), aber ein
    // dokumentierter Befund fuer T07, kein Blocker.
    $response = $this->actingAs($this->trainerA)
        ->putJson("/api/v1/anamnesis-templates/{$this->template->id}/shares", [
            'trainerIds' => [$this->trainerA->id],
        ]);

    $response->assertOk();

    $this->assertDatabaseHas('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainerA->id,
    ]);

    expect($this->template->fresh()->sharedWithTrainers->pluck('id')->all())
        ->toBe([$this->trainerA->id]);
});

// T08: Sichtbarkeitserweiterung in index() + AnamnesisTemplateResource

it('zeigt trainer b eine ihm freigegebene vorlage von trainer a in der liste an', function () {
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id]);

    $response = $this->actingAs($this->trainerB)->getJson('/api/v1/anamnesis-templates');

    $response->assertOk();
    expect(collect($response->json('data'))->pluck('id'))->toContain($this->template->id);
});

it('zeigt trainer c die vorlage nicht an wenn sie ihm nicht freigegeben wurde', function () {
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id]);

    $response = $this->actingAs($this->trainerC)->getJson('/api/v1/anamnesis-templates');

    $response->assertOk();
    expect(collect($response->json('data'))->pluck('id'))->not->toContain($this->template->id);
});

it('enthaelt sharedwithtrainerids fuer den eigentuemer-trainer beim abruf einer einzelnen vorlage', function () {
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id, $this->trainerC->id]);

    $response = $this->actingAs($this->trainerA)
        ->getJson("/api/v1/anamnesis-templates/{$this->template->id}");

    $response->assertOk();
    expect(collect($response->json('data.sharedWithTrainerIds')))
        ->toContain($this->trainerB->id, $this->trainerC->id);
});

it('enthaelt sharedwithtrainerids auch fuer einen admin beim abruf einer einzelnen vorlage', function () {
    $defaultTemplate = AnamnesisTemplate::factory()->default()->create([
        'trainer_id' => null,
    ]);

    $response = $this->actingAs($this->admin)
        ->getJson("/api/v1/anamnesis-templates/{$defaultTemplate->id}");

    $response->assertOk()
        ->assertJsonPath('data.sharedWithTrainerIds', []);
});

it('enthaelt kein sharedwithtrainerids feld fuer einen freigegebenen, aber nicht-eigentuemer trainer', function () {
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id]);

    $response = $this->actingAs($this->trainerB)
        ->getJson("/api/v1/anamnesis-templates/{$this->template->id}");

    $response->assertOk()
        ->assertJsonMissingPath('data.sharedWithTrainerIds');
});

it('fuehrt beim auflisten zu keiner zusaetzlichen query pro freigegebener vorlage', function () {
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id]);

    DB::enableQueryLog();
    $this->actingAs($this->trainerB)->getJson('/api/v1/anamnesis-templates')->assertOk();
    $queryCountForOneSharedTemplate = count(DB::getQueryLog());
    DB::flushQueryLog();
    DB::disableQueryLog();

    // Fixture-Aufbau bewusst außerhalb des Query-Logs, damit nur die
    // beiden eigentlichen `index()`-Requests verglichen werden.
    $additionalSharedTemplates = AnamnesisTemplate::factory()->count(4)->create([
        'trainer_id' => $this->trainerA->id,
        'is_default' => false,
    ]);
    foreach ($additionalSharedTemplates as $additionalTemplate) {
        $additionalTemplate->sharedWithTrainers()->attach($this->trainerB->id);
    }

    DB::enableQueryLog();
    $this->actingAs($this->trainerB)->getJson('/api/v1/anamnesis-templates')->assertOk();
    $queryCountForFiveSharedTemplates = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCountForFiveSharedTemplates)->toBe($queryCountForOneSharedTemplate);
});

// T08: Ergänzungen (Tester-Agent) — zusätzliche Edge-Cases

it('zeigt eine an mehrere trainer freigegebene vorlage fuer jeden freigegebenen trainer genau einmal an', function () {
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id, $this->trainerC->id]);

    $responseB = $this->actingAs($this->trainerB)->getJson('/api/v1/anamnesis-templates');
    $responseC = $this->actingAs($this->trainerC)->getJson('/api/v1/anamnesis-templates');

    $responseB->assertOk();
    $responseC->assertOk();

    $matchesForB = collect($responseB->json('data'))->filter(fn ($item) => $item['id'] === $this->template->id);
    $matchesForC = collect($responseC->json('data'))->filter(fn ($item) => $item['id'] === $this->template->id);

    expect($matchesForB)->toHaveCount(1);
    expect($matchesForC)->toHaveCount(1);
});

it('liefert sharedwithtrainerids als flaches array von integer-ids ohne verschachtelte user-objekte', function () {
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id, $this->trainerC->id]);

    $response = $this->actingAs($this->trainerA)
        ->getJson("/api/v1/anamnesis-templates/{$this->template->id}");

    $response->assertOk();

    $sharedIds = $response->json('data.sharedWithTrainerIds');

    expect($sharedIds)->toBeArray();
    expect($sharedIds)->toEqualCanonicalizing([$this->trainerB->id, $this->trainerC->id]);

    foreach ($sharedIds as $sharedId) {
        expect($sharedId)->toBeInt();
    }
});

it('zeigt einem trainer default-vorlagen, eigene vorlagen und freigegebene vorlagen gemeinsam in der liste an', function () {
    $defaultTemplate = AnamnesisTemplate::factory()->default()->create(['trainer_id' => null]);
    $ownTemplate = AnamnesisTemplate::factory()->create([
        'trainer_id' => $this->trainerB->id,
        'is_default' => false,
    ]);
    $unrelatedTemplate = AnamnesisTemplate::factory()->create([
        'trainer_id' => $this->trainerC->id,
        'is_default' => false,
    ]);
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id]);

    $response = $this->actingAs($this->trainerB)->getJson('/api/v1/anamnesis-templates');

    $response->assertOk();

    $ids = collect($response->json('data'))->pluck('id');

    expect($ids)->toContain($defaultTemplate->id, $ownTemplate->id, $this->template->id);
    expect($ids)->not->toContain($unrelatedTemplate->id);
});

it('laesst die sichtbarkeit fuer customer unveraendert sie sehen weiterhin nur default-vorlagen', function () {
    $defaultTemplate = AnamnesisTemplate::factory()->default()->create(['trainer_id' => null]);
    $this->template->sharedWithTrainers()->sync([$this->trainerB->id]);

    $response = $this->actingAs($this->customer)->getJson('/api/v1/anamnesis-templates');

    $response->assertOk();

    $ids = collect($response->json('data'))->pluck('id');

    expect($ids)->toContain($defaultTemplate->id);
    expect($ids)->not->toContain($this->template->id);
});
