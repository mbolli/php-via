<?php

declare(strict_types=1);

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Component;

final class Counter extends Component {
    public int $n = 0;

    public function increment(): void {
        ++$this->n;
    }

    public function slow(): void {
        bench_burn();
    }

    public function render(): View {
        return view('livewire.counter');
    }
}
