@if ($places->isNotEmpty())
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
    </ul>
@endif
