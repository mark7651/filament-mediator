@if ($places->isNotEmpty() || $hidden > 0)
    <ul class="media-places">
        @foreach ($places as $place)
            <li class="media-places__place">
                <span class="media-places__kind">{{ $place->kind() }}</span>

                @if ($place->url() === null)
                    <span class="media-places__name">{{ $place->label() }}</span>
                @else
                    <a href="{{ $place->url() }}" target="_blank" rel="noopener" class="media-places__name media-places__name--way">{{ $place->label() }}</a>
                @endif
            </li>
        @endforeach

        @if ($hidden > 0)
            <li class="media-places__place">{{ trans_choice('mediator::media.elsewhere', $hidden, ['count' => $hidden]) }}</li>
        @endif
    </ul>
@endif
