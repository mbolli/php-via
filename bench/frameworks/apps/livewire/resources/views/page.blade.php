<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Customers</title><meta name="csrf" content="{{ csrf_token() }}">@livewireStyles</head>
<body>
<main id="app">
<h1>Customers</h1>
<livewire:counter />
<livewire:ticker />
<table><thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Amount</th></tr></thead><tbody>
@foreach ($rows as $row)
<tr class="row"><td>{{ $row['id'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['email'] }}</td><td>{{ $row['amount'] }}</td></tr>
@endforeach
</tbody></table>
</main>
@livewireScripts
</body>
</html>
