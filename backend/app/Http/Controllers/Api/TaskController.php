<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class TaskController extends Controller
{
    private const MAX_PINNED_TASKS = 3;

    private const PIN_LOCK_KEY = 84001;

    /**
     * Display a listing of tasks.
     */
    public function index(): JsonResponse
    {
        $tasks = Task::orderBy('is_pinned', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'data' => $tasks,
        ], 200);
    }

    /**
     * Store a newly created task in storage.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'title' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string'],
                'status' => ['nullable', 'in:pending,completed'],
                'due_date' => ['nullable', 'date'],
            ]);
        } catch (ValidationException $e) {
            Log::warning('Task creation validation failed', [
                'actor_type' => 'authenticated_user',
                'action' => 'task_create_validation',
                'reason' => 'validation_failed',
                'failed_fields' => array_keys($e->errors()),
            ]);

            throw $e;
        }

        $task = Task::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'] ?? 'pending',
            'due_date' => $validated['due_date'] ?? null,
        ]);

        Log::info('Task created successfully', [
            'actor_type' => 'authenticated_user',
            'action' => 'task_create',
            'reason' => 'task_created_successfully',
            'task_id' => $task->id,
        ]);

        return response()->json([
            'message' => 'Task created successfully',
            'data' => $task,
        ], 201);
    }

    /**
     * Display the specified task.
     */
    public function show(string $id): JsonResponse
    {
        $task = Task::find($id);

        if (! $task) {
            return response()->json([
                'message' => 'Task not found',
            ], 404);
        }

        return response()->json([
            'data' => $task,
        ], 200);
    }

    /**
     * Update the specified task in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $updatedTask = DB::transaction(function () use ($request, $id) {
            $this->acquirePinLock();

            $task = Task::find($id);

            if (! $task) {
                return null;
            }

            $validated = $request->validate([
                'title' => ['sometimes', 'required', 'string', 'max:255'],
                'description' => ['nullable', 'string'],
                'status' => ['sometimes', 'required', 'in:pending,completed'],
                'due_date' => ['nullable', 'date'],
            ]);

            if (($validated['status'] ?? $task->status) === 'completed') {
                $validated['is_pinned'] = false;
            }

            $task->update($validated);

            return $task->fresh();
        });

        if (! $updatedTask) {
            return response()->json([
                'message' => 'Task not found',
            ], 404);
        }

        return response()->json([
            'message' => 'Task updated successfully',
            'data' => $updatedTask,
        ], 200);
    }

    /**
     * Pin or unpin the specified task while enforcing global pin rules.
     */
    public function pin(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'is_pinned' => ['required', 'boolean'],
        ]);

        $isPinned = $request->boolean('is_pinned');

        $updatedTask = DB::transaction(function () use ($id, $isPinned) {
            $this->acquirePinLock();

            $task = Task::find($id);

            if (! $task) {
                return null;
            }

            if ($isPinned) {
                if ($task->status === 'completed') {
                    throw ValidationException::withMessages([
                        'is_pinned' => ['Task yang sudah selesai tidak dapat disematkan.'],
                    ]);
                }

                if (! $task->is_pinned) {
                    $pinnedCount = Task::where('status', 'pending')
                        ->where('is_pinned', true)
                        ->count();

                    if ($pinnedCount >= self::MAX_PINNED_TASKS) {
                        throw ValidationException::withMessages([
                            'is_pinned' => ['Maksimal 3 task dapat disematkan secara bersamaan.'],
                        ]);
                    }
                }
            }

            if ($task->is_pinned !== $isPinned) {
                $task->update(['is_pinned' => $isPinned]);
            }

            return $task->fresh();
        });

        if (! $updatedTask) {
            return response()->json([
                'message' => 'Task not found',
            ], 404);
        }

        return response()->json([
            'message' => 'Task pin status updated successfully',
            'data' => $updatedTask,
        ], 200);
    }

    /**
     * Acquire transaction-scoped advisory lock on PostgreSQL to serialize pin mutations.
     */
    private function acquirePinLock(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('SELECT pg_advisory_xact_lock(?)', [self::PIN_LOCK_KEY]);
        }
    }

    /**
     * Remove the specified task from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        $task = Task::find($id);

        if (! $task) {
            return response()->json([
                'message' => 'Task not found',
            ], 404);
        }

        $task->delete();

        return response()->json([
            'message' => 'Task deleted successfully',
        ], 200);
    }
}
