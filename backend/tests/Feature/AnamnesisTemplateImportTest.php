<?php

declare(strict_types=1);

use App\Models\AnamnesisTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);
uses()->group('api', 'anamnesis');

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->trainer = User::factory()->trainer()->create();
    $this->customer = User::factory()->hasCustomer()->customer()->create();
});

it('erstellt beim admin-import eine default-vorlage ohne trainer-zuordnung', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Allgemeine Anamnese',
        'description' => 'Standard-Fragebogen',
        'questions' => [
            ['questionText' => 'Wie alt ist der Hund?', 'questionType' => 'text', 'order' => 0],
        ],
    ]));

    $response = $this->actingAs($this->admin)
        ->postJson('/api/v1/anamnesis-templates/import', ['file' => $file]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Allgemeine Anamnese')
        ->assertJsonPath('data.trainerId', null)
        ->assertJsonPath('data.isDefault', true);

    $this->assertDatabaseHas('anamnesis_templates', [
        'name' => 'Allgemeine Anamnese',
        'trainer_id' => null,
        'is_default' => true,
    ]);
});

it('erstellt beim trainer-import eine eigene, nicht-default vorlage', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Trainer-Vorlage',
        'description' => 'Vom Trainer importiert',
    ]));

    $response = $this->actingAs($this->trainer)
        ->postJson('/api/v1/anamnesis-templates/import', ['file' => $file]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Trainer-Vorlage')
        ->assertJsonPath('data.trainerId', $this->trainer->id)
        ->assertJsonPath('data.isDefault', false);

    $this->assertDatabaseHas('anamnesis_templates', [
        'name' => 'Trainer-Vorlage',
        'trainer_id' => $this->trainer->id,
        'is_default' => false,
    ]);
});

it('weist den import fuer einen customer mit 403 zurueck', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Sollte nicht erstellt werden',
    ]));

    $response = $this->actingAs($this->customer)
        ->postJson('/api/v1/anamnesis-templates/import', ['file' => $file]);

    $response->assertForbidden();

    $this->assertDatabaseMissing('anamnesis_templates', [
        'name' => 'Sollte nicht erstellt werden',
    ]);
});

it('lehnt eine import-datei groesser als 1 mb mit einem validierungsfehler ab', function () {
    $file = UploadedFile::fake()->create('template.json', 1025); // Kilobyte, > 1024 KB = 1 MB

    $response = $this->actingAs($this->trainer)
        ->postJson('/api/v1/anamnesis-templates/import', ['file' => $file]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['file']);

    $this->assertDatabaseCount('anamnesis_templates', 0);
});

it('lehnt eine import-datei mit ungueltigem json-inhalt mit 422 und einer verstaendlichen meldung ab', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', '{not valid json');

    $response = $this->actingAs($this->trainer)
        ->postJson('/api/v1/anamnesis-templates/import', ['file' => $file]);

    $response->assertStatus(422);
    expect($response->status())->not->toBe(500);

    $message = $response->json('message');
    expect($message)->not->toBeNull();
    expect($message)->toContain('JSON');

    $this->assertDatabaseCount('anamnesis_templates', 0);
});

it('lehnt eine valide json-datei mit fehlendem pflichtfeld name beim import ab', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'description' => 'Es fehlt das name-Feld',
    ]));

    $response = $this->actingAs($this->trainer)
        ->postJson('/api/v1/anamnesis-templates/import', ['file' => $file]);

    $response->assertStatus(422);
    expect($response->status())->not->toBe(500);
    expect($response->json('message'))->not->toBeNull();

    $this->assertDatabaseCount('anamnesis_templates', 0);
});

it('speichert die hochgeladene datei beim import nicht dauerhaft im storage', function () {
    Storage::fake('local');
    Storage::fake('public');

    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Allgemeine Anamnese',
    ]));

    $response = $this->actingAs($this->trainer)
        ->postJson('/api/v1/anamnesis-templates/import', ['file' => $file]);

    $response->assertCreated();

    expect(Storage::disk('local')->allFiles())->toBe([]);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('erstellt ueber den bestehenden store-endpunkt weiterhin eine vorlage fuer den trainer', function () {
    $response = $this->actingAs($this->trainer)
        ->postJson('/api/v1/anamnesis-templates', [
            'name' => 'Ueber store erstellte Vorlage',
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.trainerId', $this->trainer->id)
        ->assertJsonPath('data.isDefault', false);

    $this->assertDatabaseHas('anamnesis_templates', [
        'name' => 'Ueber store erstellte Vorlage',
        'trainer_id' => $this->trainer->id,
        'is_default' => false,
    ]);
});

it('erstellt ueber den bestehenden store-endpunkt nach dem refactoring auch fuer den admin eine vorlage', function () {
    $response = $this->actingAs($this->admin)
        ->postJson('/api/v1/anamnesis-templates', [
            'name' => 'Ueber store erstellte Admin-Vorlage',
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.trainerId', null)
        ->assertJsonPath('data.isDefault', true);

    $this->assertDatabaseHas('anamnesis_templates', [
        'name' => 'Ueber store erstellte Admin-Vorlage',
        'trainer_id' => null,
        'is_default' => true,
    ]);
});

it('fehlendes file-feld beim import wird als validierungsfehler abgelehnt', function () {
    $response = $this->actingAs($this->trainer)
        ->postJson('/api/v1/anamnesis-templates/import', []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['file']);
});

it('legt beim import keine fragen fuer eine vorlage ohne questions-feld im json an', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Minimal-Vorlage ohne Fragen',
    ]));

    $response = $this->actingAs($this->trainer)
        ->postJson('/api/v1/anamnesis-templates/import', ['file' => $file]);

    $response->assertCreated();

    $template = AnamnesisTemplate::where('name', 'Minimal-Vorlage ohne Fragen')->first();
    expect($template->questions)->toHaveCount(0);
});
