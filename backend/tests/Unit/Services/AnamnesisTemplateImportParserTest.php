<?php

declare(strict_types=1);

use App\Exceptions\AnamnesisTemplateImportException;
use App\Services\AnamnesisTemplateImportParser;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

// Bewusst an Tests\TestCase gebunden (abweichend vom Standard für
// tests/Unit/, siehe tests/Pest.php-Kommentar "ohne Container"): der Parser
// nutzt die `Validator`-Facade, die den gebooteten Laravel-Container
// benötigt (Präzedenzfall: tests/Unit/Support/DunningFeeScheduleTest.php).
// Kein RefreshDatabase, da kein DB-Zugriff stattfindet.
uses(TestCase::class);
uses()->group('unit', 'anamnesis');

beforeEach(function () {
    $this->parser = new AnamnesisTemplateImportParser;
});

it('wirft eine import-exception wenn die datei kein gültiges json enthält', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', '{invalid-json');

    expect(fn () => $this->parser->parse($file))
        ->toThrow(AnamnesisTemplateImportException::class, 'Die Datei enthält kein gültiges JSON.');
});

it('wirft eine import-exception wenn das json ein reiner skalarwert statt eines objekts ist', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode('nur ein string'));

    expect(fn () => $this->parser->parse($file))
        ->toThrow(AnamnesisTemplateImportException::class, 'Die JSON-Datei muss ein Objekt mit Vorlagendaten enthalten.');
});

it('wirft eine import-exception mit validierungs-detail wenn das json ein array ohne name-feld ist', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode(['a', 'b', 'c']));

    expect(fn () => $this->parser->parse($file))
        ->toThrow(AnamnesisTemplateImportException::class, 'Ungültige Vorlagendaten:');
});

it('wirft eine import-exception mit validierungs-detail wenn das schema nicht passt', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'description' => 'Fehlt: name',
    ]));

    expect(fn () => $this->parser->parse($file))
        ->toThrow(AnamnesisTemplateImportException::class, 'Ungültige Vorlagendaten:');
});

it('wirft eine import-exception wenn eine frage ohne pflichtfeld questionText übergeben wird', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Allgemeine Anamnese',
        'questions' => [
            ['questionType' => 'text'],
        ],
    ]));

    expect(fn () => $this->parser->parse($file))
        ->toThrow(AnamnesisTemplateImportException::class, 'Ungültige Vorlagendaten:');
});

it('liefert die gemappten attribute wenn das json dem bekannten schema entspricht', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Allgemeine Anamnese',
        'description' => 'Standard-Fragebogen',
        'questions' => [
            [
                'questionText' => 'Wie alt ist der Hund?',
                'questionType' => 'text',
                'isRequired' => true,
                'order' => 0,
            ],
            [
                'questionText' => 'Rasse?',
                'questionType' => 'select',
                'options' => ['Labrador', 'Pudel'],
                'order' => 1,
            ],
        ],
    ]));

    $attributes = $this->parser->parse($file);

    expect($attributes)->toBe([
        'name' => 'Allgemeine Anamnese',
        'description' => 'Standard-Fragebogen',
        'questions' => [
            [
                'question_text' => 'Wie alt ist der Hund?',
                'question_type' => 'text',
                'options' => null,
                'is_required' => true,
                'order' => 0,
            ],
            [
                'question_text' => 'Rasse?',
                'question_type' => 'select',
                'options' => ['Labrador', 'Pudel'],
                'is_required' => false,
                'order' => 1,
            ],
        ],
    ]);
});

it('liefert eine leere questions-liste wenn im json keine fragen enthalten sind', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Minimal-Vorlage',
    ]));

    $attributes = $this->parser->parse($file);

    expect($attributes)->toBe([
        'name' => 'Minimal-Vorlage',
        'description' => null,
        'questions' => [],
    ]);
});
