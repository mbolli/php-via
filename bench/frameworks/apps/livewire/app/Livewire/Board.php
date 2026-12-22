<?php

declare(strict_types=1);

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Board extends Component {
    public function paint(int $cell, int $colour): void {
        bench_paint($cell, $colour);
    }

    public function render(): View {
        return view('livewire.board', ['board' => bench_board()]);
    }
}
