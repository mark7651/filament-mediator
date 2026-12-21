<?php

namespace Mediator\Filament\Forms;

use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\StateCasts\Contracts\StateCast;

class PictureStateCast implements StateCast
{
    public function __construct(private RichEditor $editor) {}

    public function get(mixed $state): mixed
    {
        return MediaImagePlugin::clean($this->editor, $state);
    }

    public function set(mixed $state): mixed
    {
        return $state;
    }
}
