<?php

namespace App\Http\Controllers;

use App\Models\Board;
use App\Models\Column;
use Illuminate\Http\Request;

class ColumnController extends Controller
{
    public function index($boardId)
    {
        return Column::where('board_id', $boardId)->orderBy('position')->get();
    }

    public function store(Request $request)
    {
        // 404s (via the owner global scope) if the board isn't the user's.
        $board = Board::findOrFail($request->board_id);

        if ($board->columns()->count() >= Column::MAX_PER_BOARD) {
            return response()->json(['error' => 'A board can have at most '.Column::MAX_PER_BOARD.' columns.'], 422);
        }

        return Column::create([
            'board_id' => $request->board_id,
            'name' => $request->name,
            'position' => $request->position ?? 0,
        ]);
    }

    public function update(Request $request, Column $column)
    {
        $column->update($request->only('name', 'position'));

        return $column;
    }

    public function reorder(Request $request, Board $board)
    {
        $columnIds = $request->input('columnIds', []);
        foreach ($columnIds as $index => $id) {
            Column::where('id', $id)->where('board_id', $board->id)->update(['position' => $index]);
        }

        return $board->columns()->get();
    }

    public function destroy(Column $column)
    {
        if ($column->tasks()->count() > 0) {
            return response()->json(['error' => 'Cannot delete a column that still has tasks. Move or delete all tasks first.'], 400);
        }
        $column->delete();

        return response()->json(['success' => true]);
    }
}
