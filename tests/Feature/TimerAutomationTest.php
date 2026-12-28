<?php

namespace Tests\Feature;

use App\Models\Automation;
use App\Models\Board;
use App\Models\Column;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimerAutomationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Column $todo;

    private Column $doing;

    private Column $review;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $board = Board::create(['name' => 'Work', 'user_id' => $this->user->id]);
        $this->todo = Column::create(['board_id' => $board->id, 'name' => 'To Do', 'position' => 0]);
        $this->doing = Column::create(['board_id' => $board->id, 'name' => 'Doing', 'position' => 1]);
        $this->review = Column::create(['board_id' => $board->id, 'name' => 'Review', 'position' => 2]);

        Automation::create([
            'name' => 'Started → Doing',
            'board_id' => $board->id,
            'trigger_type' => 'timer_started',
            'trigger_config' => [],
            'actions' => [['type' => 'move_card', 'column_id' => $this->doing->id]],
            'enabled' => true,
        ]);
        Automation::create([
            'name' => 'Stopped → Review',
            'board_id' => $board->id,
            'trigger_type' => 'timer_stopped',
            'trigger_config' => [],
            'actions' => [['type' => 'move_card', 'column_id' => $this->review->id]],
            'enabled' => true,
        ]);
    }

    public function test_starting_a_timer_runs_timer_started_automation(): void
    {
        $task = Task::create(['column_id' => $this->todo->id, 'title' => 'Ship it', 'position' => 0]);

        $this->actingAs($this->user)
            ->postJson('/api/entries/start', ['task_id' => $task->id])
            ->assertSuccessful();

        $this->assertEquals($this->doing->id, $task->refresh()->column_id);
    }

    public function test_stopping_a_timer_runs_timer_stopped_automation(): void
    {
        $task = Task::create(['column_id' => $this->todo->id, 'title' => 'Ship it', 'position' => 0]);

        $this->actingAs($this->user)->postJson('/api/entries/start', ['task_id' => $task->id]);
        $this->actingAs($this->user)->postJson('/api/entries/stop')->assertSuccessful();

        $this->assertEquals($this->review->id, $task->refresh()->column_id);
    }

    public function test_stop_at_runs_timer_stopped_automation(): void
    {
        $task = Task::create(['column_id' => $this->todo->id, 'title' => 'Ship it', 'position' => 0]);

        $this->actingAs($this->user)->postJson('/api/entries/start', ['task_id' => $task->id]);
        $this->actingAs($this->user)
            ->postJson('/api/entries/stop-at', ['end_time' => now()->toDateTimeString()])
            ->assertSuccessful();

        $this->assertEquals($this->review->id, $task->refresh()->column_id);
    }

    public function test_starting_another_timer_fires_stopped_for_the_previous_card(): void
    {
        $first = Task::create(['column_id' => $this->todo->id, 'title' => 'First', 'position' => 0]);
        $second = Task::create(['column_id' => $this->todo->id, 'title' => 'Second', 'position' => 1]);

        $this->actingAs($this->user)->postJson('/api/entries/start', ['task_id' => $first->id]);
        $this->actingAs($this->user)->postJson('/api/entries/start', ['task_id' => $second->id]);

        $this->assertEquals($this->review->id, $first->refresh()->column_id);
        $this->assertEquals($this->doing->id, $second->refresh()->column_id);
    }

    public function test_subtask_timer_acts_on_the_parent_card(): void
    {
        $parent = Task::create(['column_id' => $this->todo->id, 'title' => 'Parent', 'position' => 0]);
        $subtask = Task::create([
            'column_id' => $this->todo->id, 'parent_task_id' => $parent->id, 'title' => 'Sub', 'position' => 0,
        ]);

        $this->actingAs($this->user)->postJson('/api/entries/start', ['task_id' => $subtask->id]);

        $this->assertEquals($this->doing->id, $parent->refresh()->column_id);
    }

    public function test_stale_timer_stop_runs_timer_stopped_automation(): void
    {
        $task = Task::create(['column_id' => $this->todo->id, 'title' => 'Ship it', 'position' => 0]);
        TimeEntry::create([
            'task_id' => $task->id,
            'user_id' => $this->user->id,
            'description' => 'Ship it',
            'start_time' => now()->subHours(5),
            'last_heartbeat' => now()->subHours(4), // well past the idle threshold
        ]);

        $this->artisan('timers:stop-stale')->expectsOutput('Stopped 1 stale timer(s).')->assertSuccessful();

        $this->assertEquals($this->review->id, $task->refresh()->column_id);
    }
}
