<?php

declare(strict_types=1);

use App\Exceptions\AnamnesisTemplateImportException;
use App\Services\AnamnesisTemplateImportParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

it('wirft eine import-exception wenn die datei leer ist', function () {
    $file = UploadedFile::fake()->createWithContent('template.json', '');

    expect(fn () => $this->parser->parse($file))
        ->toThrow(AnamnesisTemplateImportException::class, 'Die Datei enthält kein gültiges JSON.');
});

it('wirft eine import-exception wenn das top-level-json ein array von vorlagen-objekten statt eines einzelnen objekts ist', function () {
    // `json_decode(..., true)` dekodiert sowohl JSON-Objekte als auch
    // JSON-Arrays zu PHP-Arrays — der `is_array()`-Check allein kann sie
    // nicht unterscheiden. Ein JSON-Array mehrerer Vorlagen-Objekte besteht
    // daher den Strukturcheck, scheitert aber an der Schema-Validierung,
    // weil `name` auf oberster Ebene fehlt (die Werte liegen unter den
    // numerischen Schlüsseln 0, 1, ... statt direkt unter 'name').
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        ['name' => 'Vorlage A'],
        ['name' => 'Vorlage B'],
    ]));

    expect(fn () => $this->parser->parse($file))
        ->toThrow(AnamnesisTemplateImportException::class, 'Ungültige Vorlagendaten:');
});

it('wirft eine import-exception wenn questions mehr als 100 einträge enthält', function () {
    // Grenzwert aus T03 (`AnamnesisTemplatePayload::rules()`: `'questions' =>
    // ['array', 'max:100']`) — dieser Test stellt sicher, dass die Regel
    // auch über den Import-Pfad greift, nicht nur über `store()`/`update()`.
    $questions = array_fill(0, 101, [
        'questionText' => 'Frage',
        'questionType' => 'text',
    ]);

    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Vorlage mit zu vielen Fragen',
        'questions' => $questions,
    ]));

    try {
        $this->parser->parse($file);
    } catch (AnamnesisTemplateImportException $exception) {
        expect($exception->getMessage())
            ->toStartWith('Ungültige Vorlagendaten:')
            ->and($exception->getMessage())->toContain('100');

        return;
    }

    $this->fail('Es wurde keine AnamnesisTemplateImportException geworfen.');
});

it('akzeptiert questions mit exakt 100 einträgen als grenzwert', function () {
    $questions = array_fill(0, 100, [
        'questionText' => 'Frage',
        'questionType' => 'text',
    ]);

    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Vorlage mit genau 100 Fragen',
        'questions' => $questions,
    ]));

    $attributes = $this->parser->parse($file);

    expect($attributes['questions'])->toHaveCount(100);
});

it('fasst mehrere gleichzeitige validierungsfehler zu einer einzigen verständlichen exception zusammen', function () {
    // `name` fehlt UND die einzige Frage hat einen ungültigen `questionType`
    // — beide Verstöße gegen `AnamnesisTemplatePayload::rules()` gleichzeitig.
    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'questions' => [
            ['questionText' => 'Frage', 'questionType' => 'ungueltiger-typ'],
        ],
    ]));

    try {
        $this->parser->parse($file);
    } catch (AnamnesisTemplateImportException $exception) {
        // Es wird genau EINE Exception mit genau EINER Fehlermeldung
        // geworfen (keine Sammel-Exception, kein Absturz) — die Methode
        // liefert bewusst nur `$validator->errors()->first()`, siehe
        // `AnamnesisTemplateImportParser::parse()`. Dieser Test dokumentiert
        // dieses Verhalten explizit, anstatt es stillschweigend
        // vorauszusetzen.
        expect($exception->getMessage())->toStartWith('Ungültige Vorlagendaten:');
        expect(substr_count($exception->getMessage(), 'Ungültige Vorlagendaten:'))->toBe(1);

        return;
    }

    $this->fail('Es wurde keine AnamnesisTemplateImportException geworfen.');
});

it('legt die hochgeladene datei niemals dauerhaft im storage ab', function () {
    Storage::fake('local');
    Storage::fake('public');

    $file = UploadedFile::fake()->createWithContent('template.json', json_encode([
        'name' => 'Allgemeine Anamnese',
    ]));

    $this->parser->parse($file);

    expect(Storage::disk('local')->allFiles())->toBe([]);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});
