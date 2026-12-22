<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class BenchController {
    public function page(Request $request): View {
        return view('page', ['n' => $request->session()->get('n', 0), 'live' => bench_live(), 'rows' => bench_rows()]);
    }

    public function inc(Request $request): View {
        return view('count', ['n' => $request->session()->increment('n')]);
    }

    public function live(): View {
        return view('live', ['live' => bench_live()]);
    }

    public function board(): View {
        return view('board-page', ['board' => bench_board()]);
    }

    public function boardLive(): View {
        return view('board', ['board' => bench_board()]);
    }

    public function paint(Request $request): View {
        return view('board', ['board' => bench_paint($request->integer('cell'), $request->integer('colour'))]);
    }

    public function slow(): string {
        bench_burn();

        return 'done';
    }
}
