<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'customer');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein customer angelegt wird', function () {
    $customer = Customer::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Customer::class,
        'subject_id' => $customer->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Customer::class)
        ->where('subject_id', $customer->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein customer geändert wird', function () {
    $customer = Customer::factory()->create(['city' => 'Berlin', 'postal_code' => '10115']);

    $customer->update(['city' => 'Hamburg']);

    $entries = ActivityLog::query()
        ->where('subject_type', Customer::class)
        ->where('subject_id', $customer->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('city', 'Hamburg');
    expect($changes)->not->toHaveKey('postal_code');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein customer gelöscht wird', function () {
    $customer = Customer::factory()->create();
    $customerId = $customer->id;

    $customer->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Customer::class,
        'subject_id' => $customerId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Customer::class)
        ->where('subject_id', $customerId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('redigiert bank_iban und bank_bic im changes-feld während bank_account_holder unredigiert bleibt', function () {
    $customer = Customer::factory()->create(['bank_account_holder' => null, 'bank_iban' => null, 'bank_bic' => null]);

    $customer->update([
        'bank_account_holder' => 'Anna Muster',
        'bank_iban' => 'DE89370400440532013000',
        'bank_bic' => 'COBADEFFXXX',
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Customer::class)
        ->where('subject_id', $customer->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('bank_iban', '[REDACTED]');
    expect($changes)->toHaveKey('bank_bic', '[REDACTED]');
    expect($changes)->toHaveKey('bank_account_holder', 'Anna Muster');
});
