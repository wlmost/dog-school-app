<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\Dog;
use App\Models\DogAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);
uses()->group('api', 'dog');

beforeEach(function () {
    Storage::fake('public');

    $this->admin = User::factory()->admin()->create();
    $this->trainer = User::factory()->trainer()->create();
    $this->customer = User::factory()->customer()->create();

    $customerRecord = Customer::factory()->create(['user_id' => $this->customer->id]);
    $this->dog = Dog::factory()->create(['customer_id' => $customerRecord->id]);
});

it('lädt ein bild innerhalb des größenlimits als trainer hoch', function () {
    $file = UploadedFile::fake()->create('dog-photo.jpg', 2000, 'image/jpeg');

    $response = $this->actingAs($this->trainer)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file]);

    $response->assertCreated()
        ->assertJsonStructure([
            'data' => [
                'id',
                'dogId',
                'fileType',
                'filePath',
                'fileName',
                'uploadedAt',
                'url',
                'downloadUrl',
                'createdAt',
                'updatedAt',
            ],
        ])
        ->assertJson([
            'data' => [
                'dogId' => $this->dog->id,
                'fileType' => 'image',
                'fileName' => 'dog-photo.jpg',
            ],
        ]);

    $this->assertDatabaseHas('dog_attachments', [
        'dog_id' => $this->dog->id,
        'file_type' => 'image',
        'file_name' => 'dog-photo.jpg',
    ]);

    $attachment = DogAttachment::first();
    Storage::disk('public')->assertExists($attachment->file_path);
});

it('lädt ein video innerhalb des größenlimits als admin hoch', function () {
    $file = UploadedFile::fake()->create('dog-video.mp4', 5000, 'video/mp4');

    $response = $this->actingAs($this->admin)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file]);

    $response->assertCreated()
        ->assertJson([
            'data' => [
                'fileType' => 'video',
                'fileName' => 'dog-video.mp4',
            ],
        ]);
});

it('lädt ein dokument innerhalb des größenlimits als trainer hoch', function () {
    $file = UploadedFile::fake()->create('dog-report.pdf', 1000, 'application/pdf');

    $response = $this->actingAs($this->trainer)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file]);

    $response->assertCreated()
        ->assertJson([
            'data' => [
                'fileType' => 'document',
                'fileName' => 'dog-report.pdf',
            ],
        ]);
});

it('lädt ein video exakt am 512-mb-größenlimit als trainer hoch', function () {
    // Exakt 524288 KB (512 MB) — Grenzwert-Boundary, muss noch akzeptiert
    // werden. Die Ablehnung einen KB darüber ist bereits durch
    // "lehnt ein video über dem größenlimit..." unten abgedeckt.
    $file = UploadedFile::fake()->create('boundary.mp4', 524288, 'video/mp4');

    $response = $this->actingAs($this->trainer)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file]);

    $response->assertCreated()
        ->assertJson([
            'data' => [
                'fileType' => 'video',
                'fileName' => 'boundary.mp4',
            ],
        ]);
});

it('weist den upload für einen customer zurück', function () {
    $file = UploadedFile::fake()->create('dog-photo.jpg', 500, 'image/jpeg');

    $this->actingAs($this->customer)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file])
        ->assertForbidden();
});

it('lehnt ein bild über dem größenlimit mit einer bild-spezifischen meldung ab', function () {
    $file = UploadedFile::fake()->create('too-big.jpg', 5121, 'image/jpeg'); // 5 MB + 1 KB

    $response = $this->actingAs($this->trainer)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);

    expect($response->json('errors.file.0'))->toContain('5 MB');
});

it('lehnt ein video über dem größenlimit mit einer video-spezifischen meldung ab', function () {
    // 512 MB + 1 KB, siehe TrainingAttachmentTest.php:162 für das Vorbild
    // dieses Grenzwert-Musters (dort mit dem alten 50-MB-Limit).
    $file = UploadedFile::fake()->create('too-big.mp4', 524289, 'video/mp4');

    $response = $this->actingAs($this->trainer)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);

    expect($response->json('errors.file.0'))->toContain('512 MB');
});

it('lehnt ein dokument über dem größenlimit mit einer dokument-spezifischen meldung ab', function () {
    $file = UploadedFile::fake()->create('too-big.pdf', 10241, 'application/pdf'); // 10 MB + 1 KB

    $response = $this->actingAs($this->trainer)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);

    expect($response->json('errors.file.0'))->toContain('10 MB');
});

it('lehnt einen nicht erlaubten dateityp ab', function () {
    $file = UploadedFile::fake()->create('script.exe', 100, 'application/x-msdownload');

    $this->actingAs($this->trainer)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);
});

it('lehnt eine datei ab, deren tatsächlicher mime-typ nicht zur vorgegebenen jpg-endung passt', function () {
    // Simuliert eine umbenannte .exe: der Dateiname behauptet ".jpg",
    // der tatsächlich gemeldete MIME-Typ ist aber der eines Windows-Executables.
    // Laravels "mimes"-Regel validiert über die aus dem MIME-Typ abgeleitete
    // Erweiterung (guessExtension()), nicht über die Dateinamens-Endung —
    // ein Upload mit widersprüchlichem Mime/Name-Paar muss deshalb trotz
    // ".jpg"-Namen abgelehnt werden.
    $file = UploadedFile::fake()->create('photo.jpg', 100, 'application/x-msdownload');

    $this->actingAs($this->trainer)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);
});

it('löscht einen von einem anderen trainer hochgeladenen anhang', function () {
    $otherTrainer = User::factory()->trainer()->create();
    $file = UploadedFile::fake()->create('dog-photo.jpg', 500, 'image/jpeg');

    $uploadResponse = $this->actingAs($otherTrainer)
        ->postJson("/api/v1/dogs/{$this->dog->id}/attachments", ['file' => $file]);

    $attachmentId = $uploadResponse->json('data.id');
    $attachment = DogAttachment::findOrFail($attachmentId);

    $this->actingAs($this->trainer)
        ->deleteJson("/api/v1/dog-attachments/{$attachmentId}")
        ->assertNoContent();

    $this->assertDatabaseMissing('dog_attachments', ['id' => $attachmentId]);
    Storage::disk('public')->assertMissing($attachment->file_path);
});

it('weist das löschen für einen customer zurück', function () {
    $attachment = DogAttachment::factory()->for($this->dog)->create();

    $this->actingAs($this->customer)
        ->deleteJson("/api/v1/dog-attachments/{$attachment->id}")
        ->assertForbidden();
});

it('liefert die datei beim download aus', function () {
    $file = UploadedFile::fake()->image('test.jpg');

    $attachment = DogAttachment::factory()->for($this->dog)->create([
        'file_type' => 'image',
        'file_path' => $file->store('dog-attachments', 'public'),
        'file_name' => 'test.jpg',
    ]);

    $response = $this->actingAs($this->trainer)
        ->get("/api/v1/dog-attachments/{$attachment->id}/download");

    $response->assertOk();
    $response->assertHeader('content-disposition', 'attachment; filename=test.jpg');
});

it('weist den download für einen customer zurück', function () {
    $attachment = DogAttachment::factory()->for($this->dog)->create();

    $this->actingAs($this->customer)
        ->get("/api/v1/dog-attachments/{$attachment->id}/download")
        ->assertForbidden();
});
