<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Helpers\DatabaseHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDogRequest;
use App\Http\Requests\UpdateDogRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\CourseResource;
use App\Http\Resources\DogResource;
use App\Http\Resources\TrainingLogResource;
use App\Http\Resources\VaccinationResource;
use App\Mail\DogDeletedMail;
use App\Models\Customer;
use App\Models\Dog;
use App\Models\DogDeletionRequest;
use App\Models\TrainingSession;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Dog Controller
 *
 * Handles CRUD operations and related resources for dogs.
 */
class DogController extends Controller
{
    use AuthorizesRequests;

    /**
     * Display a listing of dogs with optional filtering.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Dog::class);

        $query = Dog::query()->with(['customer.user']);

        $user = $request->user();

        // Role-based filtering
        if ($user->isTrainer()) {
            // Trainer sees only dogs from assigned customers
            $query->whereHas('customer', function ($q) use ($user) {
                $q->where('trainer_id', $user->id);
            });
        } elseif ($user->isCustomer()) {
            // Customer sees only their own dogs
            $customer = Customer::where('user_id', $user->id)->first();
            if ($customer) {
                $query->where('customer_id', $customer->id);
            } else {
                // No customer record means no dogs
                $query->whereRaw('1 = 0');
            }
        }
        // Admin sees everything (no filter)

        // Filter by customer
        if ($request->has('customerId')) {
            $query->where('customer_id', $request->input('customerId'));
        }

        // Filter by search term (name or breed)
        if ($request->has('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', DatabaseHelper::caseInsensitiveLike(), "%{$search}%")
                    ->orWhere('breed', DatabaseHelper::caseInsensitiveLike(), "%{$search}%")
                    ->orWhere('chip_number', DatabaseHelper::caseInsensitiveLike(), "%{$search}%");
            });
        }

        // Filter by active status
        if ($request->has('isActive')) {
            $query->where('is_active', $request->boolean('isActive'));
        }

        // Filter by breed
        if ($request->has('breed')) {
            $query->where('breed', DatabaseHelper::caseInsensitiveLike(), "%{$request->input('breed')}%");
        }

        return DogResource::collection(
            $query->orderBy('name')
                ->paginate($request->input('perPage', 15))
        );
    }

    /**
     * Store a newly created dog.
     */
    public function store(StoreDogRequest $request): DogResource
    {
        $dog = Dog::create($request->validatedSnakeCase());

        return new DogResource($dog->load('customer.user'));
    }

    /**
     * Display the specified dog.
     */
    public function show(Dog $dog): DogResource
    {
        $this->authorize('view', $dog);

        return new DogResource($dog->load(['customer.user', 'vaccinations', 'trainingLogs']));
    }

    /**
     * Update the specified dog.
     */
    public function update(UpdateDogRequest $request, Dog $dog): DogResource
    {
        $this->authorize('update', $dog);

        $dog->update($request->validatedSnakeCase());

        return new DogResource($dog->fresh(['customer.user']));
    }

    /**
     * Remove the specified dog (admin only). Sends email notification to customer.
     */
    public function destroy(Dog $dog): JsonResponse
    {
        $this->authorize('delete', $dog);

        // Check for active bookings
        if ($dog->bookings()->whereIn('status', ['pending', 'confirmed'])->exists()) {
            return response()->json([
                'message' => 'Cannot delete dog with active bookings.',
            ], 422);
        }

        // Cache customer info before deletion
        $customer = $dog->customer()->with('user')->first();
        $dogName = $dog->name;

        $dog->delete();

        // Notify customer via email
        if ($customer?->user?->email) {
            Mail::to($customer->user->email)
                ->send(new DogDeletedMail($customer->user->first_name, $dogName));
        }

        return response()->json(null, 204);
    }

    /**
     * Upload a profile image for the specified dog.
     */
    public function uploadImage(Request $request, Dog $dog): DogResource
    {
        $this->authorize('update', $dog);

        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        $file = $request->file('image');
        $extension = strtolower($file->getClientOriginalExtension());

        // Delete old image if it exists
        if ($dog->profile_image && Storage::disk('public')->exists($dog->profile_image)) {
            Storage::disk('public')->delete($dog->profile_image);
        }

        $filename = 'dog_'.$dog->id.'_'.Str::uuid().'.'.$extension;
        $path = $file->storeAs('dog-images', $filename, 'public');

        $dog->update(['profile_image' => $path]);

        return new DogResource($dog->fresh(['customer.user']));
    }

    /**
     * Customer requests deletion of their own dog.
     * Admin reviews the request on the dashboard.
     */
    public function requestDeletion(Dog $dog, Request $request): JsonResponse
    {
        $this->authorize('view', $dog);

        $user = $request->user();

        if (! $user->isCustomer()) {
            return response()->json(['message' => 'Nur Kunden können Löschanfragen stellen.'], 403);
        }

        $customer = Customer::where('user_id', $user->id)->first();
        if (! $customer) {
            return response()->json(['message' => 'Kein Kundenkonto gefunden.'], 422);
        }

        // Prevent duplicate pending requests
        if (DogDeletionRequest::where('dog_id', $dog->id)->where('status', 'pending')->exists()) {
            return response()->json(['message' => 'Eine Löschanfrage für diesen Hund ist bereits ausstehend.'], 422);
        }

        DogDeletionRequest::create([
            'dog_id' => $dog->id,
            'customer_id' => $customer->id,
            'dog_name' => $dog->name,
            'status' => 'pending',
        ]);

        return response()->json(['message' => 'Löschanfrage wurde weitergeleitet.'], 201);
    }

    /**
     * Get vaccinations for the specified dog.
     */
    public function vaccinations(Dog $dog): AnonymousResourceCollection
    {
        $this->authorize('view', $dog);

        return VaccinationResource::collection(
            $dog->vaccinations()
                ->orderBy('vaccination_date', 'desc')
                ->get()
        );
    }

    /**
     * Get training logs for the specified dog.
     */
    public function trainingLogs(Dog $dog): AnonymousResourceCollection
    {
        $this->authorize('view', $dog);

        return TrainingLogResource::collection(
            $dog->trainingLogs()
                ->with(['session', 'attachments'])
                ->orderBy('created_at', 'desc')
                ->get()
        );
    }

    /**
     * Get bookings for the specified dog.
     */
    public function bookings(Dog $dog): AnonymousResourceCollection
    {
        $this->authorize('view', $dog);

        return BookingResource::collection(
            $dog->bookings()
                ->with(['trainingSession', 'customer'])
                ->orderBy('booking_date', 'desc')
                ->get()
        );
    }

    /**
     * Get the aggregated "human-dog team" overview for the specified dog:
     * owner master data, dog master data, anamnesis responses, planned
     * trainings (bookings), conducted trainings (training logs) and the
     * derived list of courses the dog has at least one booking for.
     *
     * Access is restricted to admins/trainers via the `can:trainer` route
     * middleware (see routes/api.php) — that middleware, not this
     * `authorize('view', ...)` call, is the actual access boundary against
     * customers, who SHALL NOT see this overview even for their own dog.
     * The authorize() call below is defense-in-depth, consistent with the
     * other methods in this controller.
     */
    public function overview(Dog $dog): JsonResponse
    {
        $this->authorize('view', $dog);

        $dog->load([
            'customer.user',
            'customer.trainer',
            'anamnesisResponses' => fn ($query) => $query->orderBy('completed_at', 'desc'),
            'anamnesisResponses.template',
            'anamnesisResponses.completedBy',
            'trainingLogs' => fn ($query) => $query->orderBy('created_at', 'desc'),
            'trainingLogs.trainer',
            'trainingLogs.attachments',
            'bookings' => fn ($query) => $query->orderBy('booking_date', 'desc'),
            'bookings.trainingSession.course',
            'attachments' => fn ($query) => $query->orderBy('uploaded_at', 'desc'),
        ]);

        // AnamnesisResponseResource::toArray() reads $this->dog (and
        // $this->dog->customer->user) to denormalize dogName/customerName.
        // Laravel does not back-fill the inverse "dog" relation on hasMany
        // children automatically, so without this each anamnesis response
        // would trigger its own lazy-loaded query for a dog we already have
        // fully loaded above (classic N+1).
        //
        // We reuse the already-loaded $dog instance instead of re-querying,
        // but via a clone with its own collection relations (anamnesisResponses,
        // bookings, trainingLogs) unset: AnamnesisResponseResource also renders
        // a full nested "dog" => new DogResource(...) whenever the "dog"
        // relation is loaded. Pointing that back at the original $dog — which
        // still has its full anamnesisResponses collection loaded — would
        // create a direct cycle (dog -> response -> dog -> response -> ...),
        // which json_encode() cannot serialize (observed as a 500 "Maximum
        // stack depth exceeded" during testing). The clone keeps "customer.user"
        // (needed for customerName) while breaking the cycle.
        $dogForAnamnesisResponses = clone $dog;
        $dogForAnamnesisResponses->unsetRelation('anamnesisResponses');
        $dogForAnamnesisResponses->unsetRelation('bookings');
        $dogForAnamnesisResponses->unsetRelation('trainingLogs');

        $dog->anamnesisResponses->each(
            fn ($response) => $response->setRelation('dog', $dogForAnamnesisResponses)
        );

        $courses = $dog->bookings
            ->map(function ($booking) {
                /** @var TrainingSession|null $trainingSession */
                $trainingSession = $booking->trainingSession;

                return $trainingSession?->course;
            })
            ->filter()
            ->unique('id')
            ->values();

        return response()->json([
            'dog' => new DogResource($dog),
            'courses' => CourseResource::collection($courses),
        ]);
    }
}
