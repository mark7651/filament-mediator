<div x-on:media-chosen="$wire.callMountedAction($event.detail)">
    @livewire(\Mediator\Livewire\MediaGrid::class, ['picking' => true, 'many' => true, 'intoText' => true, 'takes' => $takes], key('media-editor-'.$key))
</div>
