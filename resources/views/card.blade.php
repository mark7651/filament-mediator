@php
    $type = (string) $file->mime_type;
    $sign = match (true) {
        str_starts_with($type, 'video/') => 'heroicon-o-film',
        str_starts_with($type, 'audio/') => 'heroicon-o-musical-note',
        default => 'heroicon-o-document',
    };
    $already = in_array($file->id, $standing, true);
@endphp

<div
    class="media-card @if ($open || ($already && ! $many)) media-card--open @endif"
    data-file="{{ $file->id }}"
    wire:key="file-{{ $file->id }}"
    wire:click="{{ $deed }}({{ $file->id }})"
    x-on:keydown.enter.self="$el.click()"
    x-on:keydown.space.self.prevent="$el.click()"
    x-on:focus="roving = $el.dataset.file"
    role="button"
    tabindex="{{ $loop->first ? 0 : -1 }}"
    x-bind:tabindex="tabbable(@js($file->id))"
>
    <div class="media-card__frame">
        @if (str_starts_with($type, 'image/'))
            <img
                src="{{ $file->thumbnailUrl }}"
                alt="{{ $file->alt }}"
                loading="lazy"
                class="media-card__image"
                x-data="{ ready: false }"
                x-init="ready = $el.complete"
                x-on:load="ready = true"
                x-bind:class="ready && 'media-card__image--ready'"
            >
        @else
            @svg($sign, 'media-card__sign')
        @endif
    </div>

    @if (! $picking || $many)
        <label class="media-card__tick" wire:click.stop>
            <input
                type="checkbox"
                class="media-card__box"
                wire:click.stop="toggle({{ $file->id }})"
                tabindex="{{ $loop->first ? 0 : -1 }}"
                x-bind:tabindex="tabbable(@js($file->id))"
                @checked($ticked)
            >
            @svg('heroicon-m-check', 'media-card__check')
        </label>
    @endif

    <div class="media-card__text">
        <p class="media-card__title" title="{{ $file->prettyName }}">{{ $file->prettyName }}</p>

        <p class="media-card__facts">
            @if ($file->width && $file->height)
                {{ $file->width }}×{{ $file->height }}<span aria-hidden="true">, </span>
            @endif

            {{ \Illuminate\Support\Number::fileSize((int) $file->size, precision: 1) }}
        </p>

        @if ($already)
            <p class="media-card__already">
                @svg('heroicon-m-check', 'media-card__already-sign')
                {{ __('mediator::media.already') }}
            </p>
        @endif

        @if (! $picking)
            <p class="media-card__facts">{{ trans_choice('mediator::media.standing', (int) $file->places_count, ['count' => (int) $file->places_count]) }}</p>
        @endif
    </div>
</div>
