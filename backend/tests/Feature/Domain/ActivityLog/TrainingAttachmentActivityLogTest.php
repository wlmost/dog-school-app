<?php

declare(strict_types=1);

use App\Enums\ActivityAction;
use App\Enums\ActivityOutcome;
use App\Models\ActivityLog;
use App\Models\TrainingAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'training-attachment');

it('erzeugt genau einen activity-log-eintrag mit action created wenn ein training-attachment angelegt wird', function () {
    $trainingAttachment = TrainingAttachment::factory()->create();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => TrainingAttachment::class,
        'subject_id' => $trainingAttachment->id,
        'action' => ActivityAction::Created->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', TrainingAttachment::class)
        ->where('subject_id', $trainingAttachment->id)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('erzeugt genau einen activity-log-eintrag mit action updated und nur den geänderten spalten wenn ein training-attachment geändert wird', function () {
    $trainingAttachment = TrainingAttachment::factory()->create(['file_name' => 'alter-name.mp4']);

    $trainingAttachment->update(['file_name' => 'neuer-name.mp4']);

    $entries = ActivityLog::query()
        ->where('subject_type', TrainingAttachment::class)
        ->where('subject_id', $trainingAttachment->id)
        ->where('action', ActivityAction::Updated->value)
        ->get();

    expect($entries)->toHaveCount(1);

    $changes = $entries->first()->changes;
    expect($changes)->toHaveKey('file_name', 'neuer-name.mp4');
    expect($changes)->not->toHaveKey('uploaded_at');
});

it('erzeugt genau einen activity-log-eintrag mit action deleted wenn ein training-attachment gelöscht wird', function () {
    $trainingAttachment = TrainingAttachment::factory()->create();
    $trainingAttachmentId = $trainingAttachment->id;

    $trainingAttachment->delete();

    $this->assertDatabaseHas('activity_logs', [
        'subject_type' => TrainingAttachment::class,
        'subject_id' => $trainingAttachmentId,
        'action' => ActivityAction::Deleted->value,
        'outcome' => ActivityOutcome::Success->value,
    ]);

    $entries = ActivityLog::query()
        ->where('subject_type', TrainingAttachment::class)
        ->where('subject_id', $trainingAttachmentId)
        ->where('action', ActivityAction::Deleted->value)
        ->get();

    expect($entries)->toHaveCount(1);
});

it('speichert nur die datei-metadaten und nicht den dateiinhalt im changes-feld wenn ein training-attachment angelegt wird', function () {
    $trainingAttachment = TrainingAttachment::factory()->create([
        'file_path' => 'training_attachments/video-sitz-uebung.mp4',
        'file_name' => 'video-sitz-uebung.mp4',
    ]);

    $entry = ActivityLog::query()
        ->where('subject_type', TrainingAttachment::class)
        ->where('subject_id', $trainingAttachment->id)
        ->where('action', ActivityAction::Created->value)
        ->firstOrFail();

    // Nur der Pfad (Metadaten) landet im changes-Feld, weil der
    // Observer $model->getAttributes() übergibt — Dateien werden als
    // Pfad in der DB-Spalte referenziert, nie als Binärinhalt auf dem
    // Model selbst gehalten. Dieser Test weist das explizit nach.
    expect($entry->changes)->toHaveKey('file_path', 'training_attachments/video-sitz-uebung.mp4');
    expect(array_keys($entry->changes))->toEqualCanonicalizing([
        'id',
        'training_log_id',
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
