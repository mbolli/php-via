<?php

declare(strict_types=1);

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Ticker extends Component {
    public function render(): View {
        return view('livewire.ticker', ['live' => bench_live()]);
    }
}
