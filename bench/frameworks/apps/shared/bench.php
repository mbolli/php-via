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
