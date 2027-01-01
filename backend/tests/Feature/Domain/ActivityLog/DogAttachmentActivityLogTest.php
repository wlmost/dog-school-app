<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\DogAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'dog-attachment');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein dog-attachment angelegt wird', function () {
    $dogAttachment = DogAttachment::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => DogAttachment::class,
        'subject_id' => $dogAttachment->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', DogAttachment::class)
        ->where('subject_id', $dogAttachment->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein dog-attachment geändert wird', function () {
    $dogAttachment = DogAttachment::factory()->create(['file_name' => 'alter-name.jpg']);

    $dogAttachment->update(['file_name' => 'neuer-name.jpg']);

    $entries = ActivityLog::query()
        ->where('subject_type', DogAttachment::class)
        ->where('subject_id', $dogAttachment->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('file_name', 'neuer-name.jpg');
    expect($changes)->not->toHaveKey('uploaded_at');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein dog-attachment gelöscht wird', function () {
    $dogAttachment = DogAttachment::factory()->create();
    $dogAttachmentId = $dogAttachment->id;

    $dogAttachment->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => DogAttachment::class,
        'subject_id' => $dogAttachmentId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', DogAttachment::class)
        ->where('subject_id', $dogAttachmentId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('speichert nur die datei-metadaten und nicht den dateiinhalt im changes-feld wenn ein dog-attachment angelegt wird', function () {
    $dogAttachment = DogAttachment::factory()->create([
        'file_path' => 'dog_attachments/foto-bello.jpg',
        'file_name' => 'foto-bello.jpg',
    ]);

    $entry = ActivityLog::query()
        ->where('subject_type', DogAttachment::class)
        ->where('subject_id', $dogAttachment->id)
        ->where('action', ActivityAction::Created->value)
        ->firstOrFail();

    // Nur der Pfad (Metadaten) landet im changes-Feld, weil der
    // Observer $model->getAttributes() übergibt — Dateien werden als
    // Pfad in der DB-Spalte referenziert, nie als Binärinhalt auf dem
    // Model selbst gehalten. Dieser Test weist das explizit nach.
    expect($entry->changes)->toHaveKey('file_path', 'dog_attachments/foto-bello.jpg');
    expect(array_keys($entry->changes))->toEqualCanonicalizing([
        'id',
        'dog_id',
        'file_type',
        'file_path',
        'file_name',
        'uploaded_at',
        'updated_at',
        'created_at',
    ]);
    expect($entry->changes)->not->toHaveKey('file_content');
    expect($entry->changes)->not->toHaveKey('content');
});
