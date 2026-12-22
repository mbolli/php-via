<?php

declare(strict_types=1);

require __DIR__ . '/../../shared/bench.php';

/** @param array{v: int, cells: list<int>} $board */
function board(array $board): void {
    echo '<div id="board" data-v="', $board['v'], '">';
    foreach ($board['cells'] as $c) {
        echo '<i class="c', $c, '"></i>';
    }
    echo '</div>';
}

$path = strtok($_SERVER['REQUEST_URI'], '?');
if ($path === '/live') {
    echo '<p>Live: <b id="live">', bench_live(), '</b></p>';

    return;
}

if ($path === '/board/live') {
    board(bench_board());

    return;
}

session_start();
if (($path === '/paint' || $path === '/slow') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '-')) {
        http_response_code(403);

        return;
    }
    if ($path === '/slow') {
        bench_burn();
        echo 'done';

        return;
    }
    board(bench_paint((int) $_GET['cell'], (int) $_GET['colour']));

    return;
}
if ($path === '/inc' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '-')) {
        http_response_code(403);

        return;
    }
    $_SESSION['n'] = ($_SESSION['n'] ?? 0) + 1;
    echo '<p>Count: <b id="n">', $_SESSION['n'], '</b></p>';

    return;
}

$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
if ($path === '/board') {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Board</title><meta name="csrf" content="', $csrf, '"></head><body><main id="app"><h1>Board</h1>';
    board(bench_board());
    echo '</main></body></html>';

    return;
}
$n = $_SESSION['n'] ??= 0;
$e = static fn (int|string $v): string => htmlspecialchars((string) $v, ENT_QUOTES);
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Customers</title><meta name="csrf" content="<?php echo $csrf; ?>"></head>
<body>
<main id="app">
<h1>Customers</h1>
<div id="counter"><p>Count: <b id="n"><?php echo $n; ?></b></p></div>
<button>Add one</button>
<div id="ticker"><p>Live: <b id="live"><?php echo bench_live(); ?></b></p></div>
<table><thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Amount</th></tr></thead><tbody>
<?php foreach (bench_rows() as $row) { ?>
<tr class="row"><td><?php echo $e($row['id']); ?></td><td><?php echo $e($row['name']); ?></td><td><?php echo $e($row['email']); ?></td><td><?php echo $e($row['amount']); ?></td></tr>
<?php } ?>
</tbody></table>
</main>
</body>
</html>
