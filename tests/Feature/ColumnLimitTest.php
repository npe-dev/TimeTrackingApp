<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Column;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ColumnLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_board_accepts_fifteen_columns_and_rejects_the_next(): void
    {
        $user = User::factory()->create();
        $board = Board::create(['name' => 'Work', 'user_id' => $user->id]);

        for ($i = 0; $i < 15; $i++) {
            $this->actingAs($user)
                ->postJson('/api/columns', ['board_id' => $board->id, 'name' => "Column {$i}", 'position' => $i])
                ->assertSuccessful();
        }

        $this->actingAs($user)
            ->postJson('/api/columns', ['board_id' => $board->id, 'name' => 'One too many', 'position' => 15])
            ->assertStatus(422);

        $this->assertSame(15, Column::where('board_id', $board->id)->count());
    }
}
