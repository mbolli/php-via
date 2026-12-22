<div wire:poll.1s><div id="board" data-v="{{ $board['v'] }}">@foreach ($board['cells'] as $c)<i class="c{{ $c }}"></i>@endforeach</div></div>
