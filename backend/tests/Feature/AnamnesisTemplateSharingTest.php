<?php

declare(strict_types=1);

use App\Models\AnamnesisTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
