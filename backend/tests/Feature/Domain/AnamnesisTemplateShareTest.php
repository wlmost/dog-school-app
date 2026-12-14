<?php

declare(strict_types=1);

use App\Models\AnamnesisTemplate;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);
uses()->group('domain', 'anamnesis');

beforeEach(function () {
    $this->template = AnamnesisTemplate::factory()->create();
    $this->trainer = User::factory()->trainer()->create();
});

it('legt die tabelle anamnesis_template_shares mit den erwarteten spalten an', function () {
    expect(Schema::hasTable('anamnesis_template_shares'))->toBeTrue();
    expect(Schema::hasColumns('anamnesis_template_shares', [
        'id', 'anamnesis_template_id', 'trainer_id', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('speichert eine freigabe fuer eine vorlage und einen trainer', function () {
    DB::table('anamnesis_template_shares')->insert([
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainer->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->assertDatabaseHas('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainer->id,
    ]);
    $this->assertDatabaseCount('anamnesis_template_shares', 1);
});

it('weist eine doppelte freigabe fuer dieselbe vorlage und denselben trainer per unique-constraint zurueck', function () {
    DB::table('anamnesis_template_shares')->insert([
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainer->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('anamnesis_template_shares')->insert([
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainer->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    $this->assertDatabaseCount('anamnesis_template_shares', 1);
});

it('erlaubt dieselbe vorlage fuer unterschiedliche trainer freizugeben', function () {
    $otherTrainer = User::factory()->trainer()->create();

    DB::table('anamnesis_template_shares')->insert([
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainer->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('anamnesis_template_shares')->insert([
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $otherTrainer->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->assertDatabaseCount('anamnesis_template_shares', 2);
});

it('loescht die freigabe kaskadierend wenn die zugehoerige vorlage geloescht wird', function () {
    DB::table('anamnesis_template_shares')->insert([
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainer->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->template->delete();

    $this->assertDatabaseMissing('anamnesis_template_shares', [
        'anamnesis_template_id' => $this->template->id,
    ]);
    $this->assertDatabaseCount('anamnesis_template_shares', 0);
});

it('loescht die freigabe kaskadierend wenn der freigegebene trainer endgueltig geloescht wird', function () {
    DB::table('anamnesis_template_shares')->insert([
        'anamnesis_template_id' => $this->template->id,
        'trainer_id' => $this->trainer->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->trainer->forceDelete();

    $this->assertDatabaseMissing('anamnesis_template_shares', [
        'trainer_id' => $this->trainer->id,
    ]);
    $this->assertDatabaseCount('anamnesis_template_shares', 0);
});
