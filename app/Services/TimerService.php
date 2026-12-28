<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class TimerService
{
    /**
     * Start a timer for the given user. When starting from a task without an
     * explicit project, use the task's own project, then its parent's (subtasks
     * inherit the parent's project unless they set their own). A card with no
     * project logs with no project; the entry still belongs to the card's board
     * through its column (see TimeEntry::scopeForBoard).
     */
    public static function start(User $user, ?int $projectId, ?int $taskId, string $description = ''): TimeEntry
    {
        if (! $projectId && $taskId) {
            $task = Task::with('parentTask')->find($taskId);
            $projectId = $task?->project_id ?? $task?->parentTask?->project_id;
        }

        // Without a task there's nothing to tie the entry to a board.
        if (! $projectId && ! $taskId) {
            throw ValidationException::withMessages([
                'project_id' => ['A project is required to start a timer.'],
            ]);
        }

        $now = Carbon::now();

        // Stop any running timer first.
        static::stopAt($user, $now);

        $entry = TimeEntry::create([
            'project_id' => $projectId,
            'task_id' => $taskId,
            'description' => $description,
            'start_time' => $now,
            'last_heartbeat' => $now,
            'user_id' => $user->id,
        ]);

        static::fireAutomations('timer_started', $entry->task_id);

        return $entry;
    }

    public static function stop(User $user): void
    {
        static::stopAt($user, Carbon::now());
    }

    /** Stop the user's running timer at the given moment (e.g. backdated to idle start). */
    public static function stopAt(User $user, $endTime): void
    {
        $running = TimeEntry::where('user_id', $user->id)->whereNull('end_time')->get();

        foreach ($running as $entry) {
            $entry->update(['end_time' => $endTime]);
            static::fireAutomations('timer_stopped', $entry->task_id);
        }
    }

    /**
     * Run the card's board automations for a timer event (timer_started /
     * timer_stopped). Only timers on a card can trigger them. A subtask's timer
     * acts on its parent card, the one shown on the board.
     */
    public static function fireAutomations(string $event, ?int $taskId): void
    {
        if (! $taskId) {
            return;
        }

        $task = Task::find($taskId);
        if ($task?->parent_task_id) {
            $task = Task::find($task->parent_task_id);
        }
        if (! $task || ! $task->column_id) {
            return;
        }

        AutomationService::run($event, ['task_id' => $task->id, 'column_id' => $task->column_id]);
    }

    public static function running(User $user): ?TimeEntry
    {
        return TimeEntry::with(['project', 'task.column'])
            ->where('user_id', $user->id)
            ->whereNull('end_time')
            ->orderByDesc('start_time')
            ->first();
    }
}
