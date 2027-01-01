<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\PricingItem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'pricing-item');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein pricing-item angelegt wird', function () {
    $pricingItem = PricingItem::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => PricingItem::class,
        'subject_id' => $pricingItem->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', PricingItem::class)
        ->where('subject_id', $pricingItem->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein pricing-item geändert wird', function () {
    $pricingItem = PricingItem::factory()->create(['price' => '19.00']);

    $pricingItem->update(['price' => '29.00']);

    $entries = ActivityLog::query()
        ->where('subject_type', PricingItem::class)
        ->where('subject_id', $pricingItem->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('price', '29.00');
    expect($changes)->not->toHaveKey('category');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein pricing-item gelöscht wird', function () {
    $pricingItem = PricingItem::factory()->create();
    $pricingItemId = $pricingItem->id;

    $pricingItem->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => PricingItem::class,
        'subject_id' => $pricingItemId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', PricingItem::class)
        ->where('subject_id', $pricingItemId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
