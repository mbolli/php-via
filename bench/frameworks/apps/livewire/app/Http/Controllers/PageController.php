<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

final class PageController {
    public function __invoke(): View {
        return view('page', ['rows' => bench_rows()]);
    }
}
