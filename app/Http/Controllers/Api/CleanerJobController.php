<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\Order;
use App\Models\WorkEvidence;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CleanerJobController extends Controller
{
    use AuthorizesRequests;

    /**
     * GET /api/cleaner/jobs
     * Get available jobs (verified orders without assignment) and cleaner's assignments
     */
    public function index(Request $request)
    {
        $availableOrders = Order::with(['service', 'user'])
            ->where('status', 'verified')
            ->whereDoesntHave('assignment')
            ->orderBy('order_date')
            ->paginate(10, ['*'], 'available_page');

        $assignments = Assignment::with(['order.service', 'order.user'])
            ->where('cleaner_id', auth()->id())
            ->latest()
            ->paginate(10, ['*'], 'jobs_page');

        return response()->json([
            'message' => 'Data berhasil diambil.',
            'data' => [
                'available_orders' => [
                    'data' => $availableOrders->items(),
                    'current_page' => $availableOrders->currentPage(),
                    'last_page' => $availableOrders->lastPage(),
                    'per_page' => $availableOrders->perPage(),
                    'total' => $availableOrders->total(),
                ],
                'my_assignments' => [
                    'data' => $assignments->items(),
                    'current_page' => $assignments->currentPage(),
                    'last_page' => $assignments->lastPage(),
                    'per_page' => $assignments->perPage(),
                    'total' => $assignments->total(),
                ],
            ],
        ], 200);
    }

    /**
     * POST /api/cleaner/jobs/{order}/accept
     * Accept an available job (create assignment)
     * Reuses business logic from Cleaner\JobController@accept
     */
    public function accept(Order $order)
    {
        try {
            DB::transaction(function () use ($order) {
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                
                if ($lockedOrder->status !== 'verified' || $lockedOrder->assignment()->exists()) {
                    throw new \Exception('Pekerjaan sudah diambil atau tidak tersedia.', 409);
                }

                Assignment::create([
                    'order_id' => $lockedOrder->id,
                    'cleaner_id' => auth()->id(),
                    'accepted_at' => now(),
                    'status' => 'diterima',
                ]);
            });

            // Load the newly created assignment
            $assignment = Assignment::with(['order.service', 'order.user'])
                ->where('order_id', $order->id)
                ->first();

            return response()->json([
                'message' => 'Pekerjaan berhasil diterima.',
                'data' => [
                    'assignment' => $assignment,
                ],
            ], 201);
        } catch (\Exception $e) {
            if ($e->getCode() == 409) {
                return response()->json([
                    'message' => $e->getMessage(),
                ], 409);
            }

            return response()->json([
                'message' => 'Terjadi kesalahan saat menerima pekerjaan.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * PATCH /api/cleaner/jobs/{assignment}/status
     * Update assignment status (sedang_dikerjakan or selesai)
     * Reuses business logic from Cleaner\JobController@update
     */
    public function updateStatus(Request $request, Assignment $assignment)
    {
        // Authorization check using existing policy
        $this->authorize('update', $assignment);

        // Validate request (same rules as UpdateJobRequest)
        $validated = $request->validate([
            'status' => ['required', 'in:sedang_dikerjakan,selesai'],
            'photo_before' => ['nullable', 'image', 'mimes:jpeg,jpg,png,gif', 'max:5120'],
            'photo_after' => ['nullable', 'image', 'mimes:jpeg,jpg,png,gif', 'max:5120'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [
            'status.required' => 'Status pekerjaan wajib dipilih.',
            'status.in' => 'Status pekerjaan tidak valid.',
            'photo_before.image' => 'File harus berupa gambar.',
            'photo_before.mimes' => 'Format gambar yang diperbolehkan: JPEG, JPG, PNG, GIF.',
            'photo_before.max' => 'Ukuran gambar maksimal 5MB.',
            'photo_after.image' => 'File harus berupa gambar.',
            'photo_after.mimes' => 'Format gambar yang diperbolehkan: JPEG, JPG, PNG, GIF.',
            'photo_after.max' => 'Ukuran gambar maksimal 5MB.',
            'description.max' => 'Catatan maksimal 2000 karakter.',
        ]);

        // Business logic: validate status transition
        abort_unless(
            ($assignment->status === 'diterima' && $validated['status'] === 'sedang_dikerjakan')
            || ($assignment->status === 'sedang_dikerjakan' && $validated['status'] === 'selesai'),
            422,
            'Perubahan status pekerjaan tidak valid.'
        );

        // Load evidence
        $evidence = $assignment->evidence;

        // Validate photo requirements
        if ($validated['status'] === 'sedang_dikerjakan' && !$request->hasFile('photo_before') && !$evidence?->photo_before) {
            throw ValidationException::withMessages([
                'photo_before' => ['Foto sebelum wajib diunggah sebelum pekerjaan dimulai.'],
            ]);
        }

        if ($validated['status'] === 'selesai' && !$request->hasFile('photo_after') && !$evidence?->photo_after) {
            throw ValidationException::withMessages([
                'photo_after' => ['Foto sesudah wajib diunggah untuk menyelesaikan pekerjaan.'],
            ]);
        }

        // Execute update in transaction
        DB::transaction(function () use ($request, $assignment, $validated, $evidence) {
            $attributes = ['status' => $validated['status']];
            
            if ($validated['status'] === 'sedang_dikerjakan') {
                $attributes['started_at'] = $assignment->started_at ?? now();
            } else {
                $attributes['completed_at'] = now();
            }
            
            $assignment->update($attributes);

            // Handle work evidence
            $evidence ??= new WorkEvidence(['assignment_id' => $assignment->id]);
            
            foreach (['photo_before', 'photo_after'] as $field) {
                if ($request->hasFile($field)) {
                    if ($evidence->{$field}) {
                        Storage::disk('public')->delete($evidence->{$field});
                    }
                    $evidence->{$field} = $request->file($field)->store('work-evidences', 'public');
                }
            }
            
            $evidence->description = $validated['description'] ?? $evidence->description;
            $evidence->save();

            // Update order status
            $assignment->order()->update([
                'status' => $validated['status'] === 'selesai' ? 'completed' : 'in_progress',
            ]);
        });

        // Reload assignment with relationships
        $assignment->load(['order.service', 'order.user', 'evidence']);

        return response()->json([
            'message' => 'Status pekerjaan berhasil diperbarui.',
            'data' => [
                'assignment' => $assignment,
            ],
        ], 200);
    }
}
