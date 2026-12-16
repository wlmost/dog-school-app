<?php

declare(strict_types=1);

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('api', 'setting');

// ======== Zugriff ========

it('liefert die rechnungsrelevanten einstellungen für einen admin', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/settings/invoice-relevant')
        ->assertOk();
});

it('liefert die rechnungsrelevanten einstellungen für einen trainer', function () {
    $trainer = User::factory()->trainer()->create();

    $this->actingAs($trainer)
        ->getJson('/api/v1/settings/invoice-relevant')
        ->assertOk();
});

it('weist den zugriff für einen customer zurück', function () {
    $customer = User::factory()->customer()->create();

    $this->actingAs($customer)
        ->getJson('/api/v1/settings/invoice-relevant')
        ->assertForbidden();
});

it('weist den zugriff ohne authentifizierung zurück', function () {
    $this->getJson('/api/v1/settings/invoice-relevant')
        ->assertUnauthorized();
});

// ======== Response-Shape ========

it('liefert ausschließlich die sechs rechnungsrelevanten keys', function () {
    $trainer = User::factory()->trainer()->create();

    $response = $this->actingAs($trainer)
        ->getJson('/api/v1/settings/invoice-relevant')
        ->assertOk();

    expect($response->json('data'))->toHaveKeys([
        'companySmallBusiness',
        'companyBankAccountHolder',
        'companyBankName',
        'companyBankIban',
        'companyBankBic',
        'companyPaymentTermWeeks',
    ]);

    expect(array_keys($response->json('data')))->toHaveCount(6);
});

it('liefert company_small_business als boolean statt als string', function () {
    Setting::set('company_small_business', true, 'boolean', null, 'company');

    $trainer = User::factory()->trainer()->create();

    $response = $this->actingAs($trainer)
        ->getJson('/api/v1/settings/invoice-relevant')
        ->assertOk();

    expect($response->json('data.companySmallBusiness'))->toBeTrue();
});

it('liefert sinnvolle defaults wenn settings in der db fehlen', function () {
    // Keine SettingsSeeder-Ausführung — die settings-Tabelle ist leer.
    $trainer = User::factory()->trainer()->create();

    $response = $this->actingAs($trainer)
        ->getJson('/api/v1/settings/invoice-relevant')
        ->assertOk();

    expect($response->json('data.companySmallBusiness'))->toBeFalse();
    expect($response->json('data.companyPaymentTermWeeks'))->toBe(2);
    expect($response->json('data.companyBankAccountHolder'))->toBeNull();
    expect($response->json('data.companyBankName'))->toBeNull();
    expect($response->json('data.companyBankIban'))->toBeNull();
    expect($response->json('data.companyBankBic'))->toBeNull();
});

// ======== Regression: bestehender /settings-Endpoint bleibt admin-only ========

it('erlaubt admins weiterhin den vollzugriff auf den bestehenden settings-endpoint', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/settings')
        ->assertOk();
});

it('weist trainern weiterhin den zugriff auf den bestehenden settings-endpoint zurück', function () {
    $trainer = User::factory()->trainer()->create();

    $this->actingAs($trainer)
        ->getJson('/api/v1/settings')
        ->assertForbidden();
});
