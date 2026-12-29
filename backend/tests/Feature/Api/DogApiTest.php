<?php

declare(strict_types=1);

use App\Models\AnamnesisResponse;
use App\Models\Booking;
use App\Models\Course;
use App\Models\Customer;
use App\Models\Dog;
use App\Models\DogAttachment;
use App\Models\TrainingLog;
use App\Models\TrainingSession;
use App\Models\User;
use App\Models\Vaccination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

describe('Dog API - Index', function () {
    test('admin can list all dogs', function () {
        $admin = User::factory()->admin()->create();
        Dog::factory()->count(3)->create();

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/dogs');

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'customerId',
                        'name',
                        'breed',
                        'dateOfBirth',
                        'gender',
                        'ownerSince',
                        'ageAtAcquisition',
                        'origin',
                        'customer',
                    ],
                ],
                'links',
                'meta',
            ]);
    });

    test('trainer can list all dogs', function () {
        $trainer = User::factory()->trainer()->create();

        // Create customer assigned to this trainer with dogs
        $assignedCustomer = Customer::factory()->create(['trainer_id' => $trainer->id]);
        Dog::factory()->count(2)->create(['customer_id' => $assignedCustomer->id]);

        $response = $this->actingAs($trainer)
            ->getJson('/api/v1/dogs');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    });

    test('customer cannot list all dogs', function () {
        $customerUser = User::factory()->customer()->create();
        $customer = Customer::factory()->for($customerUser, 'user')->create();

        // Create own dogs
        Dog::factory()->count(2)->create(['customer_id' => $customer->id]);

        // Create other dogs
        Dog::factory()->count(3)->create();

        $response = $this->actingAs($customerUser)
            ->getJson('/api/v1/dogs');

        // Customer can list but only sees their own dogs (2)
        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    });

    test('unauthenticated user cannot list dogs', function () {
        $response = $this->getJson('/api/v1/dogs');

        $response->assertStatus(401);
    });

    test('can filter dogs by customer', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        Dog::factory()->count(2)->for($customer)->create();
        Dog::factory()->count(3)->create(); // Other dogs

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs?customerId={$customer->id}");

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    });

    test('can filter dogs by search term', function () {
        $admin = User::factory()->admin()->create();
        Dog::factory()->create(['name' => 'Max', 'breed' => 'Labrador']);
        Dog::factory()->create(['name' => 'Bella', 'breed' => 'German Shepherd']);
        Dog::factory()->create(['name' => 'Charlie', 'breed' => 'Beagle']);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/dogs?search=Max');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Max');
    });

    test('can filter dogs by active status', function () {
        $admin = User::factory()->admin()->create();
        Dog::factory()->count(2)->create(['is_active' => true]);
        Dog::factory()->create(['is_active' => false]);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/dogs?isActive=1');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    });

    test('can filter dogs by breed', function () {
        $admin = User::factory()->admin()->create();
        Dog::factory()->create(['breed' => 'Labrador']);
        Dog::factory()->create(['breed' => 'Golden Retriever']);
        Dog::factory()->create(['breed' => 'Beagle']);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/dogs?breed=Labrador');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');
    });

    test('trainer can only see dogs from assigned customers', function () {
        $trainer = User::factory()->trainer()->create();

        // Create customers assigned to this trainer
        $assignedCustomer1 = Customer::factory()->create(['trainer_id' => $trainer->id]);
        $assignedCustomer2 = Customer::factory()->create(['trainer_id' => $trainer->id]);

        // Create dogs for assigned customers
        Dog::factory()->count(2)->create(['customer_id' => $assignedCustomer1->id]);
        Dog::factory()->count(1)->create(['customer_id' => $assignedCustomer2->id]);

        // Create dogs for other customers (different trainer)
        $otherTrainer = User::factory()->trainer()->create();
        $otherCustomer = Customer::factory()->create(['trainer_id' => $otherTrainer->id]);
        Dog::factory()->count(3)->create(['customer_id' => $otherCustomer->id]);

        $response = $this->actingAs($trainer)
            ->getJson('/api/v1/dogs');

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data'); // Only see 3 dogs from assigned customers
    });

    test('customer can only see their own dogs', function () {
        $customerUser = User::factory()->customer()->create();
        $customer = Customer::factory()->for($customerUser, 'user')->create();

        // Create dogs for this customer
        Dog::factory()->count(2)->create(['customer_id' => $customer->id]);

        // Create dogs for other customers
        Dog::factory()->count(5)->create();

        $response = $this->actingAs($customerUser)
            ->getJson('/api/v1/dogs');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data'); // Only see own 2 dogs

        // Verify all dogs belong to this customer
        foreach ($response->json('data') as $dog) {
            expect($dog['customerId'])->toBe($customer->id);
        }
    });

    test('customer without customer record sees no dogs', function () {
        $customerUserWithoutRecord = User::factory()->customer()->create();

        // Create some dogs for other customers
        Dog::factory()->count(5)->create();

        $response = $this->actingAs($customerUserWithoutRecord)
            ->getJson('/api/v1/dogs');

        $response->assertStatus(200)
            ->assertJsonCount(0, 'data');
    });

    test('admin can see all dogs regardless of trainer assignment', function () {
        $admin = User::factory()->admin()->create();

        // Create dogs for different trainers
        $trainer1 = User::factory()->trainer()->create();
        $trainer2 = User::factory()->trainer()->create();

        $customer1 = Customer::factory()->create(['trainer_id' => $trainer1->id]);
        $customer2 = Customer::factory()->create(['trainer_id' => $trainer2->id]);

        Dog::factory()->count(3)->create(['customer_id' => $customer1->id]);
        Dog::factory()->count(2)->create(['customer_id' => $customer2->id]);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/dogs');

        $response->assertStatus(200)
            ->assertJsonCount(5, 'data'); // Admin sees all dogs
    });
});

describe('Dog API - Show', function () {
    test('admin can view any dog', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $dog->id)
            ->assertJsonPath('data.name', $dog->name);
    });

    test('trainer can view any dog', function () {
        $trainer = User::factory()->trainer()->create();
        $dog = Dog::factory()->create();

        $response = $this->actingAs($trainer)
            ->getJson("/api/v1/dogs/{$dog->id}");

        $response->assertStatus(200);
    });

    test('customer can view own dog', function () {
        $customerUser = User::factory()->customer()->create();
        $customer = Customer::factory()->for($customerUser, 'user')->create();
        $dog = Dog::factory()->for($customer)->create();

        $response = $this->actingAs($customerUser)
            ->getJson("/api/v1/dogs/{$dog->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $dog->id);
    });

    test('customer cannot view other customers dogs', function () {
        $customerUser = User::factory()->customer()->create();
        Customer::factory()->for($customerUser, 'user')->create();
        $otherDog = Dog::factory()->create();

        $response = $this->actingAs($customerUser)
            ->getJson("/api/v1/dogs/{$otherDog->id}");

        $response->assertStatus(403);
    });
});

describe('Dog API - Store', function () {
    test('admin can create dog', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        $data = [
            'customerId' => $customer->id,
            'name' => 'Max',
            'breed' => 'Labrador',
            'dateOfBirth' => '2020-05-15',
            'gender' => 'male',
            'chipNumber' => 'ABC123456789',
            'weight' => 30.5,
            'color' => 'Golden',
            'isActive' => true,
        ];

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Max')
            ->assertJsonPath('data.breed', 'Labrador');

        $this->assertDatabaseHas('dogs', [
            'name' => 'Max',
            'chip_number' => 'ABC123456789',
        ]);
    });

    test('trainer can create dog', function () {
        $trainer = User::factory()->trainer()->create();
        $customer = Customer::factory()->create();

        $data = [
            'customerId' => $customer->id,
            'name' => 'Bella',
            'breed' => 'German Shepherd',
            'dateOfBirth' => '2019-08-20',
            'gender' => 'female',
        ];

        $response = $this->actingAs($trainer)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(201);
    });

    test('customer cannot create dog', function () {
        $customerUser = User::factory()->customer()->create();
        $customer = Customer::factory()->for($customerUser, 'user')->create();

        $data = [
            'customerId' => $customer->id,
            'name' => 'Charlie',
            'breed' => 'Beagle',
            'dateOfBirth' => '2021-03-10',
            'gender' => 'male',
        ];

        $response = $this->actingAs($customerUser)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(403);
    });

    test('validates required fields', function () {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['customerId', 'name', 'breed', 'gender']);
    });

    it('erstellt einen hund ohne geburtsdatum erfolgreich', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        $data = [
            'customerId' => $customer->id,
            'name' => 'Peanut',
            'breed' => 'Chihuahua',
            'gender' => 'female',
        ];

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Peanut')
            ->assertJsonPath('data.dateOfBirth', null);

        $this->assertDatabaseHas('dogs', [
            'name' => 'Peanut',
            'date_of_birth' => null,
        ]);
    });

    test('validates chip number uniqueness', function () {
        $admin = User::factory()->admin()->create();
        Dog::factory()->create(['chip_number' => 'UNIQUE123']);

        $data = [
            'customerId' => Customer::factory()->create()->id,
            'name' => 'Test',
            'breed' => 'Test Breed',
            'dateOfBirth' => '2020-01-01',
            'gender' => 'male',
            'chipNumber' => 'UNIQUE123',
        ];

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['chipNumber']);
    });

    test('validates date of birth is in the past', function () {
        $admin = User::factory()->admin()->create();

        $data = [
            'customerId' => Customer::factory()->create()->id,
            'name' => 'Future Dog',
            'breed' => 'Test',
            'dateOfBirth' => now()->addDays(1)->toDateString(),
            'gender' => 'male',
        ];

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['dateOfBirth']);
    });

    it('erstellt einen hund mit den drei herkunfts-/übernahmefeldern', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        $data = [
            'customerId' => $customer->id,
            'name' => 'Rex',
            'breed' => 'Mixed Breed',
            'dateOfBirth' => '2020-05-15',
            'gender' => 'male',
            'ownerSince' => '2023-06-01',
            'ageAtAcquisition' => 'ca. 2 Jahre',
            'origin' => 'shelter',
        ];

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(201)
            ->assertJsonPath('data.ownerSince', '2023-06-01')
            ->assertJsonPath('data.ageAtAcquisition', 'ca. 2 Jahre')
            ->assertJsonPath('data.origin', 'shelter');

        $this->assertDatabaseHas('dogs', [
            'name' => 'Rex',
            'age_at_acquisition' => 'ca. 2 Jahre',
            'origin' => 'shelter',
        ]);

        $createdDog = Dog::where('name', 'Rex')->firstOrFail();
        expect($createdDog->owner_since->toDateString())->toBe('2023-06-01');
    });

    it('erstellt einen hund ohne die drei herkunfts-/übernahmefelder und lässt sie null', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        $data = [
            'customerId' => $customer->id,
            'name' => 'Luna',
            'breed' => 'Poodle',
            'dateOfBirth' => '2021-02-01',
            'gender' => 'female',
        ];

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(201)
            ->assertJsonPath('data.ownerSince', null)
            ->assertJsonPath('data.ageAtAcquisition', null)
            ->assertJsonPath('data.origin', null);

        $this->assertDatabaseHas('dogs', [
            'name' => 'Luna',
            'owner_since' => null,
            'age_at_acquisition' => null,
            'origin' => null,
        ]);
    });

    it('weist einen ungültigen origin-wert mit 422 zurück', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        $data = [
            'customerId' => $customer->id,
            'name' => 'Bruno',
            'breed' => 'Beagle',
            'dateOfBirth' => '2020-01-01',
            'gender' => 'male',
            'origin' => 'invalid-origin',
        ];

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['origin']);
    });

    it('behandelt einen leeren string als origin wie null (globale ConvertEmptyStringsToNull-Middleware)', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        $data = [
            'customerId' => $customer->id,
            'name' => 'Nala',
            'breed' => 'Mixed Breed',
            'dateOfBirth' => '2020-01-01',
            'gender' => 'female',
            'origin' => '',
        ];

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(201)
            ->assertJsonPath('data.origin', null);

        $this->assertDatabaseHas('dogs', [
            'name' => 'Nala',
            'origin' => null,
        ]);
    });

    it('weist einen ownerSince-wert in der zukunft mit 422 zurück', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        $data = [
            'customerId' => $customer->id,
            'name' => 'Milo',
            'breed' => 'Mixed Breed',
            'dateOfBirth' => '2020-01-01',
            'gender' => 'male',
            'ownerSince' => now()->addDay()->toDateString(),
        ];

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['ownerSince']);
    });

    it('akzeptiert ownerSince exakt heute als grenzwert für before_or_equal', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        $data = [
            'customerId' => $customer->id,
            'name' => 'Frieda',
            'breed' => 'Mixed Breed',
            'dateOfBirth' => '2020-01-01',
            'gender' => 'female',
            'ownerSince' => now()->toDateString(),
        ];

        $response = $this->actingAs($admin)
            ->postJson('/api/v1/dogs', $data);

        $response->assertStatus(201)
            ->assertJsonPath('data.ownerSince', now()->toDateString());

        $this->assertDatabaseHas('dogs', [
            'name' => 'Frieda',
        ]);
    });
});

describe('Dog API - Update', function () {
    test('admin can update any dog', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create(['name' => 'Old Name']);

        $response = $this->actingAs($admin)
            ->patchJson("/api/v1/dogs/{$dog->id}", [
                'name' => 'New Name',
                'weight' => 35.0,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'New Name');

        $this->assertDatabaseHas('dogs', [
            'id' => $dog->id,
            'name' => 'New Name',
        ]);
    });

    test('trainer can update any dog', function () {
        $trainer = User::factory()->trainer()->create();
        $dog = Dog::factory()->create();

        $response = $this->actingAs($trainer)
            ->patchJson("/api/v1/dogs/{$dog->id}", [
                'color' => 'Black',
            ]);

        $response->assertStatus(200);
    });

    test('customer can update their own dog', function () {
        $customerUser = User::factory()->customer()->create();
        $customer = Customer::factory()->for($customerUser, 'user')->create();
        $dog = Dog::factory()->for($customer)->create(['name' => 'Old Name']);

        $response = $this->actingAs($customerUser)
            ->patchJson("/api/v1/dogs/{$dog->id}", [
                'name' => 'New Name',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'New Name');
    });

    test('customer cannot update another customer\'s dog', function () {
        $customerUser = User::factory()->customer()->create();
        $otherCustomerUser = User::factory()->customer()->create();
        $otherCustomer = Customer::factory()->for($otherCustomerUser, 'user')->create();
        $dog = Dog::factory()->for($otherCustomer)->create();

        $response = $this->actingAs($customerUser)
            ->patchJson("/api/v1/dogs/{$dog->id}", [
                'name' => 'New Name',
            ]);

        $response->assertStatus(403);
    });

    it('aktualisiert die drei herkunfts-/übernahmefelder eines hundes', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create([
            'owner_since' => null,
            'age_at_acquisition' => null,
            'origin' => null,
        ]);

        $response = $this->actingAs($admin)
            ->patchJson("/api/v1/dogs/{$dog->id}", [
                'ownerSince' => '2022-09-15',
                'ageAtAcquisition' => 'ca. 6 Monate',
                'origin' => 'breeder',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.ownerSince', '2022-09-15')
            ->assertJsonPath('data.ageAtAcquisition', 'ca. 6 Monate')
            ->assertJsonPath('data.origin', 'breeder');

        $this->assertDatabaseHas('dogs', [
            'id' => $dog->id,
            'age_at_acquisition' => 'ca. 6 Monate',
            'origin' => 'breeder',
        ]);
        expect($dog->refresh()->owner_since->toDateString())->toBe('2022-09-15');
    });

    it('setzt die drei herkunfts-/übernahmefelder explizit auf null zurück', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create([
            'owner_since' => '2022-01-01',
            'age_at_acquisition' => 'ca. 3 Jahre',
            'origin' => 'private',
        ]);

        $response = $this->actingAs($admin)
            ->patchJson("/api/v1/dogs/{$dog->id}", [
                'ownerSince' => null,
                'ageAtAcquisition' => null,
                'origin' => null,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.ownerSince', null)
            ->assertJsonPath('data.ageAtAcquisition', null)
            ->assertJsonPath('data.origin', null);

        $this->assertDatabaseHas('dogs', [
            'id' => $dog->id,
            'owner_since' => null,
            'age_at_acquisition' => null,
            'origin' => null,
        ]);
    });
});

describe('Dog API - Delete', function () {
    test('admin can delete dog without active bookings', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();

        $response = $this->actingAs($admin)
            ->deleteJson("/api/v1/dogs/{$dog->id}");

        $response->assertStatus(204);
        $this->assertSoftDeleted('dogs', ['id' => $dog->id]);
    });

    test('cannot delete dog with active bookings', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();
        Booking::factory()->for($dog)->create(['status' => 'confirmed']);

        $response = $this->actingAs($admin)
            ->deleteJson("/api/v1/dogs/{$dog->id}");

        $response->assertStatus(422)
            ->assertJson([
                'message' => 'Cannot delete dog with active bookings.',
            ]);
    });

    test('trainer cannot delete dog', function () {
        $trainer = User::factory()->trainer()->create();
        $dog = Dog::factory()->create();

        $response = $this->actingAs($trainer)
            ->deleteJson("/api/v1/dogs/{$dog->id}");

        $response->assertStatus(403);
    });

    test('customer cannot delete dog', function () {
        $customerUser = User::factory()->customer()->create();
        $customer = Customer::factory()->for($customerUser, 'user')->create();
        $dog = Dog::factory()->for($customer)->create();

        $response = $this->actingAs($customerUser)
            ->deleteJson("/api/v1/dogs/{$dog->id}");

        $response->assertStatus(403);
    });
});

describe('Dog API - Related Resources', function () {
    test('can get dog vaccinations', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();
        Vaccination::factory()->count(3)->for($dog)->create();

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/vaccinations");

        $response->assertStatus(200)
            ->assertJsonCount(3, 'data');
    });

    test('can get dog training logs', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();
        TrainingLog::factory()->count(2)->for($dog)->create();

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/training-logs");

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    });

    test('can get dog bookings', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();
        Booking::factory()->count(4)->for($dog)->create();

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/bookings");

        $response->assertStatus(200)
            ->assertJsonCount(4, 'data');
    });

    test('customer can view own dog vaccinations', function () {
        $customerUser = User::factory()->customer()->create();
        $customer = Customer::factory()->for($customerUser, 'user')->create();
        $dog = Dog::factory()->for($customer)->create();
        Vaccination::factory()->count(2)->for($dog)->create();

        $response = $this->actingAs($customerUser)
            ->getJson("/api/v1/dogs/{$dog->id}/vaccinations");

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    });
});

describe('Dog API - Upload Image', function () {
    beforeEach(function () {
        Storage::fake('public');
    });

    test('admin can upload profile image for a dog', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();
        $file = UploadedFile::fake()->image('dog-photo.jpg');

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/dogs/{$dog->id}/upload-image", [
                'image' => $file,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $dog->id)
            ->assertJsonStructure(['data' => ['profileImageUrl']]);

        $this->assertDatabaseHas('dogs', ['id' => $dog->id]);
        $updatedDog = Dog::find($dog->id);
        $this->assertNotNull($updatedDog->profile_image);
        Storage::disk('public')->assertExists($updatedDog->profile_image);
    });

    test('trainer can upload profile image for a dog', function () {
        $trainer = User::factory()->trainer()->create();
        $dog = Dog::factory()->create();
        $file = UploadedFile::fake()->image('dog-photo.png');

        $response = $this->actingAs($trainer)
            ->postJson("/api/v1/dogs/{$dog->id}/upload-image", [
                'image' => $file,
            ]);

        $response->assertStatus(200);
    });

    test('customer can upload profile image for their own dog', function () {
        $customerUser = User::factory()->customer()->create();
        $customer = Customer::factory()->for($customerUser, 'user')->create();
        $dog = Dog::factory()->for($customer)->create();
        $file = UploadedFile::fake()->image('dog-photo.jpg');

        $response = $this->actingAs($customerUser)
            ->postJson("/api/v1/dogs/{$dog->id}/upload-image", [
                'image' => $file,
            ]);

        $response->assertStatus(200);
    });

    test('customer cannot upload profile image for another customer dog', function () {
        $customerUser = User::factory()->customer()->create();
        $otherCustomerUser = User::factory()->customer()->create();
        $otherCustomer = Customer::factory()->for($otherCustomerUser, 'user')->create();
        $dog = Dog::factory()->for($otherCustomer)->create();
        $file = UploadedFile::fake()->image('dog-photo.jpg');

        $response = $this->actingAs($customerUser)
            ->postJson("/api/v1/dogs/{$dog->id}/upload-image", [
                'image' => $file,
            ]);

        $response->assertStatus(403);
    });

    test('upload image requires image field', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/dogs/{$dog->id}/upload-image", []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['image']);
    });

    test('upload image rejects non-image files', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();
        $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/dogs/{$dog->id}/upload-image", [
                'image' => $file,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['image']);
    });

    test('uploading new image replaces old image', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();

        $firstFile = UploadedFile::fake()->image('first.jpg');
        $this->actingAs($admin)
            ->postJson("/api/v1/dogs/{$dog->id}/upload-image", ['image' => $firstFile]);

        $firstPath = Dog::find($dog->id)->profile_image;
        Storage::disk('public')->assertExists($firstPath);

        $secondFile = UploadedFile::fake()->image('second.jpg');
        $this->actingAs($admin)
            ->postJson("/api/v1/dogs/{$dog->id}/upload-image", ['image' => $secondFile]);

        $secondPath = Dog::find($dog->id)->profile_image;
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
    });
});

describe('Dog API - Overview', function () {
    it('liefert für einen admin die aggregierte team-übersicht eines hundes', function () {
        $admin = User::factory()->admin()->create();
        $trainerUser = User::factory()->trainer()->create();
        $customer = Customer::factory()->for($trainerUser, 'trainer')->create();
        $dog = Dog::factory()->for($customer)->create();

        AnamnesisResponse::factory()->for($dog)->completed()->create();
        TrainingLog::factory()->for($dog)->create();
        $session = TrainingSession::factory()->create();
        Booking::factory()->create([
            'dog_id' => $dog->id,
            'customer_id' => $customer->id,
            'training_session_id' => $session->id,
        ]);

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'dog' => [
                    'id',
                    'name',
                    'customer' => ['id', 'user', 'trainer'],
                    'anamnesisResponses',
                    'trainingLogs',
                    'bookings',
                    'attachments',
                ],
                'courses',
            ])
            ->assertJsonPath('dog.id', $dog->id)
            ->assertJsonCount(1, 'dog.anamnesisResponses')
            ->assertJsonCount(1, 'dog.trainingLogs')
            ->assertJsonCount(1, 'dog.bookings')
            ->assertJsonCount(1, 'courses');
    });

    it('liefert die übersicht für einen trainer auch für einen hund der ihm nicht zugeordnet ist', function () {
        $trainer = User::factory()->trainer()->create();
        $otherTrainer = User::factory()->trainer()->create();
        $customer = Customer::factory()->for($otherTrainer, 'trainer')->create();
        $dog = Dog::factory()->for($customer)->create();

        $response = $this->actingAs($trainer)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(200)
            ->assertJsonPath('dog.id', $dog->id);
    });

    it('liefert die übersicht für einen trainer wenn der kunde des hundes keinen zugeordneten trainer hat', function () {
        $trainer = User::factory()->trainer()->create();
        $customer = Customer::factory()->create(['trainer_id' => null]);
        $dog = Dog::factory()->for($customer)->create();

        $response = $this->actingAs($trainer)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(200)
            ->assertJsonPath('dog.id', $dog->id);
    });

    it('weist die übersicht für einen kunden auch beim eigenen hund zurück', function () {
        $customerUser = User::factory()->customer()->create();
        $customer = Customer::factory()->for($customerUser, 'user')->create();
        $dog = Dog::factory()->for($customer)->create();

        $response = $this->actingAs($customerUser)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(403);
    });

    it('weist eine nicht authentifizierte anfrage zurück', function () {
        $dog = Dog::factory()->create();

        $response = $this->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(401);
    });

    it('sortiert trainingseinträge absteigend nach erstellungsdatum', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();

        $older = TrainingLog::factory()->for($dog)->create();
        $older->forceFill(['created_at' => now()->subDays(2)])->save();
        $newer = TrainingLog::factory()->for($dog)->create();
        $newer->forceFill(['created_at' => now()->subDay()])->save();

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(200)
            ->assertJsonPath('dog.trainingLogs.0.id', $newer->id)
            ->assertJsonPath('dog.trainingLogs.1.id', $older->id);
    });

    it('sortiert buchungen absteigend nach buchungsdatum', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $dog = Dog::factory()->for($customer)->create();

        $older = Booking::factory()->create([
            'dog_id' => $dog->id,
            'customer_id' => $customer->id,
            'booking_date' => now()->subDays(5),
        ]);
        $newer = Booking::factory()->create([
            'dog_id' => $dog->id,
            'customer_id' => $customer->id,
            'booking_date' => now()->subDay(),
        ]);

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(200)
            ->assertJsonPath('dog.bookings.0.id', $newer->id)
            ->assertJsonPath('dog.bookings.1.id', $older->id);
    });

    it('sortiert anamnese-antworten absteigend nach abschlussdatum', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();

        $older = AnamnesisResponse::factory()->for($dog)->create([
            'completed_at' => now()->subDays(3),
        ]);
        $newer = AnamnesisResponse::factory()->for($dog)->create([
            'completed_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(200)
            ->assertJsonPath('dog.anamnesisResponses.0.id', $newer->id)
            ->assertJsonPath('dog.anamnesisResponses.1.id', $older->id);
    });

    it('sortiert medien-anhänge absteigend nach upload-zeitpunkt', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();

        $older = DogAttachment::factory()->for($dog)->create(['uploaded_at' => now()->subDays(2)]);
        $newer = DogAttachment::factory()->for($dog)->create(['uploaded_at' => now()->subDay()]);

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(200)
            ->assertJsonCount(2, 'dog.attachments')
            ->assertJsonPath('dog.attachments.0.id', $newer->id)
            ->assertJsonPath('dog.attachments.1.id', $older->id);
    });

    it('sortiert drei medien-anhänge absteigend nach upload-zeitpunkt unabhängig von der anlage-reihenfolge', function () {
        // Anlage-Reihenfolge (und damit auch die Auto-Increment-ID-Reihenfolge)
        // entspricht bewusst NICHT der uploaded_at-Reihenfolge: zuerst der
        // mittlere, dann der älteste, zuletzt der neueste Anhang. Würde die
        // overview() versehentlich nach `id` statt nach `uploaded_at`
        // sortieren, würde dieser Test die abweichende Reihenfolge aufdecken.
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();

        $middle = DogAttachment::factory()->for($dog)->create(['uploaded_at' => now()->subDays(5)]);
        $oldest = DogAttachment::factory()->for($dog)->create(['uploaded_at' => now()->subDays(10)]);
        $newest = DogAttachment::factory()->for($dog)->create(['uploaded_at' => now()->subDay()]);

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(200)
            ->assertJsonCount(3, 'dog.attachments')
            ->assertJsonPath('dog.attachments.0.id', $newest->id)
            ->assertJsonPath('dog.attachments.1.id', $middle->id)
            ->assertJsonPath('dog.attachments.2.id', $oldest->id);
    });

    it('dedupliziert kurse über mehrere buchungen desselben kurses hinweg', function () {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $dog = Dog::factory()->for($customer)->create();
        $course = Course::factory()->create();
        $sessions = TrainingSession::factory()->count(3)->create(['course_id' => $course->id]);

        foreach ($sessions as $session) {
            Booking::factory()->create([
                'dog_id' => $dog->id,
                'customer_id' => $customer->id,
                'training_session_id' => $session->id,
            ]);
        }

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(200)
            ->assertJsonCount(1, 'courses')
            ->assertJsonPath('courses.0.id', $course->id);
    });

    it('liefert leere listen für einen hund ohne anamnese, buchungen oder trainingseinträge', function () {
        $admin = User::factory()->admin()->create();
        $dog = Dog::factory()->create();

        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");

        $response->assertStatus(200)
            ->assertJsonCount(0, 'dog.anamnesisResponses')
            ->assertJsonCount(0, 'dog.trainingLogs')
            ->assertJsonCount(0, 'dog.bookings')
            ->assertJsonCount(0, 'dog.attachments')
            ->assertJsonCount(0, 'courses');
    });

    it('löst für mehrere anamnese-antworten desselben hundes keine zusätzlichen queries aus und befüllt dogname/customername korrekt', function () {
        $admin = User::factory()->admin()->create();
        $trainerUser = User::factory()->trainer()->create();
        $customer = Customer::factory()->for($trainerUser, 'trainer')->create();
        $dog = Dog::factory()->for($customer)->create();

        AnamnesisResponse::factory()->count(3)->for($dog)->completed()->create();

        DB::enableQueryLog();
        $response = $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/overview");
        $queryCountForThreeResponses = count(DB::getQueryLog());
        DB::flushQueryLog();
        DB::disableQueryLog();

        $response->assertStatus(200)
            ->assertJsonCount(3, 'dog.anamnesisResponses');

        foreach ($response->json('dog.anamnesisResponses') as $anamnesisResponse) {
            expect($anamnesisResponse['dogName'])->toBe($dog->name);
            expect($anamnesisResponse['customerName'])->toBe($customer->user->fullName);
        }

        // Fixture-Aufbau bewusst außerhalb des Query-Logs, damit nur die
        // beiden eigentlichen overview()-Requests verglichen werden.
        AnamnesisResponse::factory()->count(5)->for($dog)->completed()->create();

        DB::enableQueryLog();
        $this->actingAs($admin)
            ->getJson("/api/v1/dogs/{$dog->id}/overview")
            ->assertStatus(200);
        $queryCountForEightResponses = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($queryCountForEightResponses)->toBe($queryCountForThreeResponses);
    });
});
