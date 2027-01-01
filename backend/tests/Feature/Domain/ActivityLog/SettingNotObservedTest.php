<?php

declare(strict_types=1);

use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);
uses()->group('domain', 'setting');

// App\Models\Setting ist absichtlich NICHT in config('activitylog.observed_models')
// enthalten. Begründung: openspec/changes/instrument-remaining-activity-log/design.md,
// Abschnitt "Bewusst ausgeschlossen: Setting" — der bestehende Redaktionsmechanismus
// (ActivityLogRecorder::redact()) matcht nur über Spaltennamen, aber Setting speichert
// Geheimnisse (z. B. key = 'smtp_password') und harmlose Werte (z. B. key = 'company_name')
// in derselben Spalte `value`. Ohne einen wertbasierten Redaktionsmechanismus würde eine
// Beobachtung entweder jede Setting-Änderung unkenntlich machen (Audit-Log wertlos) oder
// das SMTP-Passwort im Klartext protokollieren. Dieser Test verhindert, dass ein künftiger
// "alle restlichen Models ergänzen"-Commit Setting versehentlich doch einträgt.

it('erzeugt keinen activity-log-eintrag wenn ein setting angelegt wird', function () {
    $setting = Setting::create([
        'key' => 'company_name',
        'value' => 'Hundeschule Musterstadt',
        'type' => 'string',
        'group' => 'company',
    ]);

    $this->assertDatabaseMissing('activity_logs', [
        'subject_type' => Setting::class,
        'subject_id' => $setting->id,
    ]);

    expect(ActivityLog::query()->where('subject_type', Setting::class)->count())->toBe(0);
});

it('erzeugt keinen activity-log-eintrag wenn ein setting mit dem schlüssel smtp_password angelegt und geändert wird', function () {
    $setting = Setting::create([
        'key' => 'smtp_password',
        'value' => 'geheimes-passwort',
        'type' => 'string',
        'group' => 'email',
    ]);

    $setting->update(['value' => 'neues-geheimes-passwort']);

    $this->assertDatabaseMissing('activity_logs', [
        'subject_type' => Setting::class,
        'subject_id' => $setting->id,
    ]);

    expect(ActivityLog::query()->where('subject_type', Setting::class)->count())->toBe(0);
});

it('erzeugt keinen activity-log-eintrag wenn ein setting gelöscht wird', function () {
    $setting = Setting::create([
        'key' => 'maintenance_mode',
        'value' => '0',
        'type' => 'boolean',
        'group' => 'system',
    ]);
    $settingId = $setting->id;

    $setting->delete();

    $this->assertDatabaseMissing('activity_logs', [
        'subject_type' => Setting::class,
        'subject_id' => $settingId,
    ]);

    expect(ActivityLog::query()->where('subject_type', Setting::class)->count())->toBe(0);
});
