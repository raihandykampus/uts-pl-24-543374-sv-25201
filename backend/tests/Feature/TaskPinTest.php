<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskPinTest extends TestCase
{
    use RefreshDatabase;

    /**
     * AC-1: Authenticated user can pin and unpin a pending task,
     * and pinned tasks appear before unpinned tasks in GET /api/tasks.
     */
    public function test_authenticated_user_can_pin_unpin_and_pinned_tasks_appear_first(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $olderTask = Task::factory()->create([
            'title' => 'Older Important Task',
            'status' => 'pending',
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(10),
        ]);

        $newerTask = Task::factory()->create([
            'title' => 'Newer Normal Task',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Pin the older task
        $pinResponse = $this->patchJson('/api/tasks/'.$olderTask->id.'/pin', [
            'is_pinned' => true,
        ]);

        $pinResponse->assertStatus(200)
            ->assertJson([
                'message' => 'Task pin status updated successfully',
                'data' => [
                    'id' => $olderTask->id,
                    'is_pinned' => true,
                ],
            ]);

        // Pinned older task must appear before unpinned newer task
        $listResponse = $this->getJson('/api/tasks');
        $listResponse->assertStatus(200);

        $ids = collect($listResponse->json('data'))->pluck('id')->all();
        $this->assertSame([$olderTask->id, $newerTask->id], $ids);

        // Unpin the task
        $unpinResponse = $this->patchJson('/api/tasks/'.$olderTask->id.'/pin', [
            'is_pinned' => false,
        ]);

        $unpinResponse->assertStatus(200)
            ->assertJson([
                'message' => 'Task pin status updated successfully',
                'data' => [
                    'id' => $olderTask->id,
                    'is_pinned' => false,
                ],
            ]);

        $this->assertDatabaseHas('tasks', [
            'id' => $olderTask->id,
            'is_pinned' => false,
        ]);
    }

    /**
     * AC-2: Maximum 3 pending tasks can be pinned globally; re-pinning is idempotent;
     * 4th pin is rejected with 422; unpinning frees a slot.
     */
    public function test_maximum_three_pending_tasks_can_be_pinned_globally(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $task1 = Task::factory()->create(['status' => 'pending']);
        $task2 = Task::factory()->create(['status' => 'pending']);
        $task3 = Task::factory()->create(['status' => 'pending']);
        $task4 = Task::factory()->create(['status' => 'pending']);

        foreach ([$task1, $task2, $task3] as $task) {
            $this->patchJson('/api/tasks/'.$task->id.'/pin', ['is_pinned' => true])
                ->assertStatus(200)
                ->assertJsonPath('data.is_pinned', true);
        }

        // Re-pinning an already pinned task must be idempotent
        $this->patchJson('/api/tasks/'.$task1->id.'/pin', ['is_pinned' => true])
            ->assertStatus(200)
            ->assertJsonPath('data.is_pinned', true);

        // Attempting to pin a 4th task when 3 are already pinned must fail with 422
        $fourthResponse = $this->patchJson('/api/tasks/'.$task4->id.'/pin', [
            'is_pinned' => true,
        ]);

        $fourthResponse->assertStatus(422)
            ->assertJsonValidationErrors(['is_pinned']);

        $this->assertDatabaseHas('tasks', [
            'id' => $task4->id,
            'is_pinned' => false,
        ]);

        // Unpin one task to free a slot
        $this->patchJson('/api/tasks/'.$task1->id.'/pin', ['is_pinned' => false])
            ->assertStatus(200)
            ->assertJsonPath('data.is_pinned', false);

        // Pinning the 4th task now succeeds
        $this->patchJson('/api/tasks/'.$task4->id.'/pin', ['is_pinned' => true])
            ->assertStatus(200)
            ->assertJsonPath('data.is_pinned', true);
    }

    /**
     * AC-3 (part 1): A completed task cannot be pinned and returns 422.
     */
    public function test_completed_task_cannot_be_pinned(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $completedTask = Task::factory()->create([
            'status' => 'completed',
        ]);

        $response = $this->patchJson('/api/tasks/'.$completedTask->id.'/pin', [
            'is_pinned' => true,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['is_pinned']);
    }

    /**
     * AC-3 (part 2): A pinned task is automatically unpinned when marked as completed via PUT.
     */
    public function test_pinned_task_is_automatically_unpinned_when_completed(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $task = Task::factory()->create([
            'status' => 'pending',
        ]);

        $this->patchJson('/api/tasks/'.$task->id.'/pin', ['is_pinned' => true])
            ->assertStatus(200)
            ->assertJsonPath('data.is_pinned', true);

        $updateResponse = $this->putJson('/api/tasks/'.$task->id, [
            'status' => 'completed',
        ]);

        $updateResponse->assertStatus(200)
            ->assertJson([
                'message' => 'Task updated successfully',
                'data' => [
                    'id' => $task->id,
                    'status' => 'completed',
                    'is_pinned' => false,
                ],
            ]);

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'completed',
            'is_pinned' => false,
        ]);
    }

    /**
     * Pin endpoint validates that is_pinned is a boolean.
     */
    public function test_pin_endpoint_requires_boolean_is_pinned(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $task = Task::factory()->create(['status' => 'pending']);

        $response = $this->patchJson('/api/tasks/'.$task->id.'/pin', [
            'is_pinned' => 'invalid-value',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['is_pinned']);
    }

    /**
     * AC-4 (part 1): Unauthenticated request to pin endpoint returns 401.
     */
    public function test_unauthenticated_user_cannot_pin_task(): void
    {
        $response = $this->patchJson('/api/tasks/1/pin', [
            'is_pinned' => true,
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Unauthenticated.',
            ]);
    }

    /**
     * AC-4 (part 2): Pinning a non-existent task returns 404 with "Task not found".
     */
    public function test_pinning_non_existent_task_returns_404(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->patchJson('/api/tasks/99999/pin', [
            'is_pinned' => true,
        ]);

        $response->assertStatus(404)
            ->assertJson([
                'message' => 'Task not found',
            ]);
    }
}
