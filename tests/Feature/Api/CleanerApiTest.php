<?php

namespace Tests\Feature\Api;

use App\Models\Assignment;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkEvidence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CleanerApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $cleaner;
    protected User $mahasiswa;
    protected Service $service;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        // Create test users
        $this->cleaner = User::factory()->create(['role' => 'cleaner']);
        $this->mahasiswa = User::factory()->create(['role' => 'mahasiswa']);
        
        // Create test service
        $this->service = Service::create([
            'name' => 'Pembersihan Kamar',
            'description' => 'Layanan pembersihan kamar kos',
            'price' => 50000,
            'duration' => 60,
            'status' => true,
        ]);

        // Setup fake storage
        Storage::fake('public');
    }

    protected function createOrder(array $overrides = []): Order
    {
        return Order::create(array_merge([
            'user_id' => $this->mahasiswa->id,
            'service_id' => $this->service->id,
            'order_date' => now()->addDay()->toDateString(),
            'order_time' => '10:00',
            'address' => 'Test Address',
            'status' => 'verified',
        ], $overrides));
    }

    protected function createAssignment(Order $order, User $cleaner, array $overrides = []): Assignment
    {
        return Assignment::create(array_merge([
            'order_id' => $order->id,
            'cleaner_id' => $cleaner->id,
            'accepted_at' => now(),
            'status' => 'diterima',
        ], $overrides));
    }

    /** @test */
    public function login_returns_token_for_cleaner()
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => $this->cleaner->email,
            'password' => 'password',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'token',
                    'token_type',
                    'expires_at',
                    'user' => ['id', 'name', 'email', 'role', 'phone'],
                ],
            ])
            ->assertJson([
                'data' => [
                    'token_type' => 'Bearer',
                    'user' => [
                        'email' => $this->cleaner->email,
                        'role' => 'cleaner',
                    ],
                ],
            ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $this->cleaner->id,
            'tokenable_type' => User::class,
        ]);
    }

    /** @test */
    public function login_rejects_invalid_credentials()
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => $this->cleaner->email,
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(401)
            ->assertJson(['message' => 'Email atau password salah.']);
    }

    /** @test */
    public function login_rejects_non_cleaner_role()
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => $this->mahasiswa->email,
            'password' => 'password',
        ]);

        $response->assertStatus(403)
            ->assertJson(['message' => 'API hanya tersedia untuk Cleaner.']);
    }

    /** @test */
    public function get_jobs_returns_available_orders_and_assignments()
    {
        $token = $this->cleaner->createToken('test')->plainTextToken;

        // Create verified order (available)
        $availableOrder = $this->createOrder();

        // Create assignment for this cleaner
        $myOrder = $this->createOrder();
        $myAssignment = $this->createAssignment($myOrder, $this->cleaner);

        // Create assignment for another cleaner (should not appear)
        $otherCleaner = User::factory()->create(['role' => 'cleaner']);
        $otherOrder = $this->createOrder();
        $this->createAssignment($otherOrder, $otherCleaner);

        $response = $this->withToken($token)->getJson('/api/cleaner/jobs');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'available_orders' => ['data', 'current_page', 'last_page', 'per_page', 'total'],
                    'my_assignments' => ['data', 'current_page', 'last_page', 'per_page', 'total'],
                ],
            ]);

        // Verify available order is present
        $this->assertCount(1, $response->json('data.available_orders.data'));
        $this->assertEquals($availableOrder->id, $response->json('data.available_orders.data.0.id'));

        // Verify only my assignment is present
        $this->assertCount(1, $response->json('data.my_assignments.data'));
        $this->assertEquals($myAssignment->id, $response->json('data.my_assignments.data.0.id'));
    }

    /** @test */
    public function get_jobs_requires_authentication()
    {
        $response = $this->getJson('/api/cleaner/jobs');

        $response->assertStatus(401);
    }

    /** @test */
    public function accept_job_creates_assignment()
    {
        $token = $this->cleaner->createToken('test')->plainTextToken;

        $order = $this->createOrder();

        $response = $this->withToken($token)
            ->postJson("/api/cleaner/jobs/{$order->id}/accept");

        $response->assertStatus(201)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'assignment' => ['id', 'order_id', 'cleaner_id', 'status', 'accepted_at'],
                ],
            ])
            ->assertJson([
                'message' => 'Pekerjaan berhasil diterima.',
                'data' => [
                    'assignment' => [
                        'order_id' => $order->id,
                        'cleaner_id' => $this->cleaner->id,
                        'status' => 'diterima',
                    ],
                ],
            ]);

        $this->assertDatabaseHas('assignments', [
            'order_id' => $order->id,
            'cleaner_id' => $this->cleaner->id,
            'status' => 'diterima',
        ]);
    }

    /** @test */
    public function accept_job_prevents_double_acceptance()
    {
        $token = $this->cleaner->createToken('test')->plainTextToken;

        $order = $this->createOrder();

        // First acceptance
        $this->withToken($token)->postJson("/api/cleaner/jobs/{$order->id}/accept");

        // Second acceptance should fail
        $response = $this->withToken($token)
            ->postJson("/api/cleaner/jobs/{$order->id}/accept");

        $response->assertStatus(409)
            ->assertJson(['message' => 'Pekerjaan sudah diambil atau tidak tersedia.']);
    }

    /** @test */
    public function accept_job_requires_authentication()
    {
        $order = $this->createOrder();

        $response = $this->postJson("/api/cleaner/jobs/{$order->id}/accept");

        $response->assertStatus(401);
    }

    /** @test */
    public function update_status_to_sedang_dikerjakan_with_photo_before()
    {
        $token = $this->cleaner->createToken('test')->plainTextToken;

        $order = $this->createOrder();
        $assignment = $this->createAssignment($order, $this->cleaner);

        $photo = UploadedFile::fake()->image('before.jpg', 800, 600)->size(1024);

        $response = $this->withToken($token)
            ->patchJson("/api/cleaner/jobs/{$assignment->id}/status", [
                'status' => 'sedang_dikerjakan',
                'photo_before' => $photo,
                'description' => 'Mulai membersihkan kamar',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Status pekerjaan berhasil diperbarui.',
                'data' => [
                    'assignment' => [
                        'id' => $assignment->id,
                        'status' => 'sedang_dikerjakan',
                    ],
                ],
            ]);

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'status' => 'sedang_dikerjakan',
        ]);

        $this->assertDatabaseHas('work_evidences', [
            'assignment_id' => $assignment->id,
            'description' => 'Mulai membersihkan kamar',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'in_progress',
        ]);

        Storage::disk('public')->assertExists(
            WorkEvidence::where('assignment_id', $assignment->id)->first()->photo_before
        );
    }

    /** @test */
    public function update_status_requires_photo_before_for_sedang_dikerjakan()
    {
        $token = $this->cleaner->createToken('test')->plainTextToken;

        $order = $this->createOrder();
        $assignment = $this->createAssignment($order, $this->cleaner);

        $response = $this->withToken($token)
            ->patchJson("/api/cleaner/jobs/{$assignment->id}/status", [
                'status' => 'sedang_dikerjakan',
                // No photo_before
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['photo_before']);
    }

    /** @test */
    public function update_status_to_selesai_with_photo_after()
    {
        $token = $this->cleaner->createToken('test')->plainTextToken;

        $order = $this->createOrder(['status' => 'in_progress']);
        $assignment = $this->createAssignment($order, $this->cleaner, [
            'status' => 'sedang_dikerjakan',
            'started_at' => now()->subHour(),
        ]);
        WorkEvidence::create([
            'assignment_id' => $assignment->id,
            'photo_before' => 'work-evidences/before.jpg',
            'description' => 'Started',
        ]);

        $photo = UploadedFile::fake()->image('after.jpg', 800, 600)->size(1024);

        $response = $this->withToken($token)
            ->patchJson("/api/cleaner/jobs/{$assignment->id}/status", [
                'status' => 'selesai',
                'photo_after' => $photo,
                'description' => 'Pekerjaan selesai dengan baik',
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'Status pekerjaan berhasil diperbarui.',
                'data' => [
                    'assignment' => [
                        'id' => $assignment->id,
                        'status' => 'selesai',
                    ],
                ],
            ]);

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'status' => 'selesai',
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'completed',
        ]);

        $evidence = WorkEvidence::where('assignment_id', $assignment->id)->first();
        Storage::disk('public')->assertExists($evidence->photo_after);
        $this->assertEquals('Pekerjaan selesai dengan baik', $evidence->description);
    }

    /** @test */
    public function update_status_prevents_invalid_transition()
    {
        $token = $this->cleaner->createToken('test')->plainTextToken;

        $order = $this->createOrder();
        $assignment = $this->createAssignment($order, $this->cleaner);

        $photo = UploadedFile::fake()->image('before.jpg');

        // Try to skip from diterima to selesai
        $response = $this->withToken($token)
            ->patchJson("/api/cleaner/jobs/{$assignment->id}/status", [
                'status' => 'selesai',
                'photo_before' => $photo,
            ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function update_status_enforces_authorization()
    {
        $token = $this->cleaner->createToken('test')->plainTextToken;
        $otherCleaner = User::factory()->create(['role' => 'cleaner']);

        $order = $this->createOrder();
        $assignment = $this->createAssignment($order, $otherCleaner); // Different cleaner

        $photo = UploadedFile::fake()->image('before.jpg');

        $response = $this->withToken($token)
            ->patchJson("/api/cleaner/jobs/{$assignment->id}/status", [
                'status' => 'sedang_dikerjakan',
                'photo_before' => $photo,
            ]);

        $response->assertStatus(403);
    }

    /** @test */
    public function update_status_requires_authentication()
    {
        $order = $this->createOrder();
        $assignment = $this->createAssignment($order, $this->cleaner);

        $response = $this->patchJson("/api/cleaner/jobs/{$assignment->id}/status", [
            'status' => 'sedang_dikerjakan',
        ]);

        $response->assertStatus(401);
    }

    /** @test */
    public function logout_revokes_current_token()
    {
        $user = $this->cleaner;
        $token = $user->createToken('test')->plainTextToken;

        // Verify token works
        $this->withToken($token)->getJson('/api/cleaner/jobs')->assertStatus(200);

        // Verify token exists in database
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
        ]);

        // Logout
        $response = $this->withToken($token)->postJson('/api/cleaner/logout');

        $response->assertStatus(200)
            ->assertJson(['message' => 'Logout berhasil.']);

        // Token should be removed from database
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
        ]);
    }
}
