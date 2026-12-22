<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Board</title><meta name="csrf" content="{{ csrf_token() }}">@livewireStyles</head>
<body>
<main id="app">
<h1>Board</h1>
<livewire:board />
</main>
@livewireScripts
</body>
</html>
