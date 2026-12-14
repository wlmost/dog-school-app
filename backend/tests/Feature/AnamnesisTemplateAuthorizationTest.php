<?php

declare(strict_types=1);

use App\Models\AnamnesisTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('api', 'anamnesis');

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->trainer = User::factory()->trainer()->create();
    $this->otherTrainer = User::factory()->trainer()->create();
    $this->customer = User::factory()->hasCustomer()->customer()->create();
});

it('erlaubt dem admin das aktualisieren einer eigenen default-vorlage', function () {
    $ownDefaultTemplate = AnamnesisTemplate::factory()->create([
        'trainer_id' => null,
        'is_default' => true,
    ]);

    $response = $this->actingAs($this->admin)
        ->putJson("/api/v1/anamnesis-templates/{$ownDefaultTemplate->id}", [
            'name' => 'Aktualisierte Default-Vorlage',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.name', 'Aktualisierte Default-Vorlage');
});

it('erlaubt dem admin das loeschen einer eigenen default-vorlage', function () {
    $ownDefaultTemplate = AnamnesisTemplate::factory()->create([
        'trainer_id' => null,
        'is_default' => true,
    ]);

    $response = $this->actingAs($this->admin)
        ->deleteJson("/api/v1/anamnesis-templates/{$ownDefaultTemplate->id}");

    $response->assertNoContent();

    $this->assertDatabaseMissing('anamnesis_templates', ['id' => $ownDefaultTemplate->id]);
});

it('lehnt den zugriff eines trainers ohne freigabe auf eine private vorlage eines anderen trainers ab', function () {
    $privateTemplate = AnamnesisTemplate::factory()->create([
        'trainer_id' => $this->otherTrainer->id,
        'is_default' => false,
    ]);

    $response = $this->actingAs($this->trainer)
        ->getJson("/api/v1/anamnesis-templates/{$privateTemplate->id}");

    $response->assertForbidden();
});

it('gewaehrt einem trainer mit freigabe lesezugriff auf eine private vorlage eines anderen trainers', function () {
    $sharedTemplate = AnamnesisTemplate::factory()->create([
        'trainer_id' => $this->otherTrainer->id,
        'is_default' => false,
    ]);
    $sharedTemplate->sharedWithTrainers()->attach($this->trainer->id);

    $response = $this->actingAs($this->trainer)
        ->getJson("/api/v1/anamnesis-templates/{$sharedTemplate->id}");

    $response->assertOk()
        ->assertJsonPath('data.id', $sharedTemplate->id);
});

it('lehnt den zugriff eines customers auf eine private trainer-vorlage ab', function () {
    $privateTemplate = AnamnesisTemplate::factory()->create([
        'trainer_id' => $this->trainer->id,
        'is_default' => false,
    ]);

    $response = $this->actingAs($this->customer)
        ->getJson("/api/v1/anamnesis-templates/{$privateTemplate->id}");

    $response->assertForbidden();
});

it('gewaehrt einem customer lesezugriff auf eine default-vorlage', function () {
    $defaultTemplate = AnamnesisTemplate::factory()->create([
        'trainer_id' => null,
        'is_default' => true,
    ]);

    $response = $this->actingAs($this->customer)
        ->getJson("/api/v1/anamnesis-templates/{$defaultTemplate->id}");

    $response->assertOk()
        ->assertJsonPath('data.id', $defaultTemplate->id);
});

it('lehnt das aktualisieren einer freigegebenen vorlage durch den freigegebenen trainer ab', function () {
    $sharedTemplate = AnamnesisTemplate::factory()->create([
        'trainer_id' => $this->otherTrainer->id,
        'is_default' => false,
    ]);
    $sharedTemplate->sharedWithTrainers()->attach($this->trainer->id);

    $response = $this->actingAs($this->trainer)
        ->putJson("/api/v1/anamnesis-templates/{$sharedTemplate->id}", [
            'name' => 'Unerlaubte Aenderung',
        ]);

    $response->assertForbidden();

    $this->assertDatabaseHas('anamnesis_templates', [
        'id' => $sharedTemplate->id,
        'name' => $sharedTemplate->name,
    ]);
});

it('lehnt das loeschen einer freigegebenen vorlage durch den freigegebenen trainer ab', function () {
    $sharedTemplate = AnamnesisTemplate::factory()->create([
        'trainer_id' => $this->otherTrainer->id,
        'is_default' => false,
    ]);
    $sharedTemplate->sharedWithTrainers()->attach($this->trainer->id);

    $response = $this->actingAs($this->trainer)
        ->deleteJson("/api/v1/anamnesis-templates/{$sharedTemplate->id}");

    $response->assertForbidden();

    $this->assertDatabaseHas('anamnesis_templates', ['id' => $sharedTemplate->id]);
});
