<?php

declare(strict_types=1);

/** @return list<array{id: int, name: string, email: string, amount: string}> the same 100 rows in every app */
function bench_rows(): array {
    $rows = [];
    for ($i = 1; $i <= 100; ++$i) {
        $rows[] = ['id' => $i, 'name' => "Customer <{$i}>", 'email' => "customer{$i}@example.com", 'amount' => number_format($i * 13.37, 2)];
    }

    return $rows;
}

/** The value every open tab shows, for the apps that poll. A file on tmpfs is the cheapest store they could have. */
function bench_live(): int {
    return (int) @file_get_contents('/dev/shm/bench-live');
}

/** @return array{v: int, cells: list<int>} the board every tab shows: 20 by 20 colours and a number that counts the changes */
function bench_board(): array {
    return json_decode((string) @file_get_contents('/dev/shm/bench-board'), true) ?? bench_board_empty();
}

/** @return array{v: int, cells: list<int>} */
function bench_board_empty(): array {
    return ['v' => 0, 'cells' => array_fill(0, 400, 0)];
}

/**
 * @param array{v: int, cells: list<int>} $board
 *
 * @return array{v: int, cells: list<int>}
 */
function bench_painted(array $board, int $cell, int $colour): array {
    $board['cells'][max(0, min(399, $cell))] = max(0, min(7, $colour));
    ++$board['v'];

    return $board;
}

/** @return array{v: int, cells: list<int>} the board after the change, kept in a file on tmpfs */
function bench_paint(int $cell, int $colour): array {
    $f = fopen('/dev/shm/bench-board', 'c+');
    flock($f, LOCK_EX);
    $board = bench_painted(json_decode((string) stream_get_contents($f), true) ?? bench_board_empty(), $cell, $colour);
    rewind($f);
    ftruncate($f, 0);
    fwrite($f, (string) json_encode($board));
    fclose($f);

    return $board;
}

/** Work that keeps the CPU busy for 200 ms of its time, such as a report or an image. */
function bench_burn(): void {
    $used = static function (): float {
        $r = getrusage();

        return $r['ru_utime.tv_sec'] + $r['ru_stime.tv_sec'] + ($r['ru_utime.tv_usec'] + $r['ru_stime.tv_usec']) / 1e6;
    };
    $h = '';
    for ($end = $used() + 0.2; $used() < $end;) {
        for ($i = 0; $i < 500; ++$i) {
            $h = hash('sha256', $h . $i);
        }
    }
}
