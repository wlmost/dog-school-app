<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\CreditPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'credit-package');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein credit-package angelegt wird', function () {
    $creditPackage = CreditPackage::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => CreditPackage::class,
        'subject_id' => $creditPackage->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', CreditPackage::class)
        ->where('subject_id', $creditPackage->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein credit-package geändert wird', function () {
    $creditPackage = CreditPackage::factory()->create(['name' => '5-Session Package']);

    $creditPackage->update(['name' => '10-Session Package']);

    $entries = ActivityLog::query()
        ->where('subject_type', CreditPackage::class)
        ->where('subject_id', $creditPackage->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('name', '10-Session Package');
    expect($changes)->not->toHaveKey('price');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein credit-package gelöscht wird', function () {
    $creditPackage = CreditPackage::factory()->create();
    $creditPackageId = $creditPackage->id;

    $creditPackage->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => CreditPackage::class,
        'subject_id' => $creditPackageId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', CreditPackage::class)
        ->where('subject_id', $creditPackageId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
