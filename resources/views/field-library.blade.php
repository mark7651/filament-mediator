<div x-on:media-chosen="$wire.callSchemaComponentMethod(@js($key), 'chosen', $event.detail); close()">
    @livewire(\Mediator\Livewire\MediaGrid::class, ['picking' => true, 'many' => $many ?? false, 'takes' => $takes, 'standing' => $standing], key('media-field-'.$key))
</div>
