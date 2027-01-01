<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'booking');

it('erzeugt genau einen activity-log-eintrag mit action created wenn eine booking angelegt wird', function () {
    $booking = Booking::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Booking::class,
        'subject_id' => $booking->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Booking::class)
        ->where('subject_id', $booking->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn eine booking geändert wird', function () {
    $booking = Booking::factory()->create(['notes' => 'Ursprüngliche Notiz']);

    $booking->update(['status' => Booking::factory()->confirmed()->make()->status]);

    $entries = ActivityLog::query()
        ->where('subject_type', Booking::class)
        ->where('subject_id', $booking->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('status', 'confirmed');
    expect($changes)->not->toHaveKey('notes');
});

it('erfasst im changes-feld alle gleichzeitig geänderten spalten wenn eine booking mehrere felder auf einmal ändert', function () {
    $booking = Booking::factory()->create([
        'status' => 'pending',
        'attended' => false,
        'notes' => 'Ursprüngliche Notiz',
    ]);

    $booking->update([
        'status' => 'cancelled',
        'cancellation_reason' => 'Kunde erkrankt',
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Booking::class)
        ->where('subject_id', $booking->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('status', 'cancelled');
    expect($changes)->toHaveKey('cancellation_reason', 'Kunde erkrankt');
    expect($changes)->not->toHaveKey('notes');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn eine booking gelöscht wird', function () {
    $booking = Booking::factory()->create();
    $bookingId = $booking->id;

    $booking->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => Booking::class,
        'subject_id' => $bookingId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', Booking::class)
        ->where('subject_id', $bookingId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});
