<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToWriteFile;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Mediator\Filament\Pages\Library;
use Mediator\Livewire\MediaGrid;
use Mediator\Models\Media;
use Mediator\Models\MediaLibrary;
use Mediator\Tests\Fixtures\BeforePolicy;
use Mediator\Tests\Fixtures\ClosedPolicy;
use Mediator\Tests\Fixtures\HidingPolicy;
use Mediator\Tests\Fixtures\Person;
use Mediator\Tests\Fixtures\QueryPolicy;
use Mediator\Tests\Fixtures\ReadOnlyPolicy;
use Mediator\Tests\Fixtures\SelectivePolicy;
use Mediator\Tests\Fixtures\ShutPolicy;
use Mediator\Tests\Fixtures\ViewOnlyPolicy;
use Mediator\Uploads\Upload;

beforeEach(function () {
    Storage::fake('public');

    config()->set('mediator.disk', 'public');

    $this->actingAs(new Person);
});

afterEach(function () {
    File::deleteDirectory(app()->langPath('vendor/mediator'));
});

function libraryPicture(string $name = 'kartynka.jpg', int $width = 1200, int $height = 800): UploadedFile
{
    $canvas = imagecreatetruecolor($width, $height);
    imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, imagecolorallocate($canvas, 40, 90, 200));

    ob_start();
    imagejpeg($canvas, null, 90);
    $bytes = (string) ob_get_clean();
    imagedestroy($canvas);

    return UploadedFile::fake()->createWithContent($name, $bytes);
}

function libraryFile(string $name = 'kartynka', ?string $alt = null): Media
{
    $file = Upload::store(libraryPicture($name.'.jpg'));

    if ($alt !== null) {
        $file->setCustomProperty('alt', $alt)->save();
    }

    return $file;
}

function libraryDocument(string $name = 'dohovir'): Media
{
    return Upload::store(UploadedFile::fake()->createWithContent($name.'.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"));
}

it('shows the library as a wall of every file in it', function () {
    $files = collect(range(1, 3))->map(fn (int $number): Media => libraryFile('kartynka-'.$number));

    $wall = livewire(MediaGrid::class);

    foreach ($files as $file) {
        $wall->assertSee($file->name);
    }
});

it('stands in the panel as a section of its own with the group, icon and sort of the plugin', function () {
    $this->get('/admin/media')->assertOk()->assertSee('<style', false);

    expect(Library::getNavigationGroup())->toBe('Settings')
        ->and(Library::getNavigationSort())->toBe(3)
        ->and(Library::getNavigationLabel())->toBe('Media library');
});

it('holds back the rest of the library until the wall is asked for more', function () {
    collect(range(1, 30))->each(fn (int $number): Media => libraryFile('kartynka-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT)));

    livewire(MediaGrid::class)
        ->assertSee('kartynka-30')
        ->assertDontSee('kartynka-01')
        ->call('loadMore')
        ->assertSee('kartynka-01');
});

it('finds a file by its name and by its alt text', function () {
    libraryFile('obkladynka', 'zahid sontsia');
    libraryFile('portret', 'a hand shake');

    livewire(MediaGrid::class)
        ->set('search', 'obklad')
        ->assertSee('obkladynka')
        ->assertDontSee('portret')
        ->set('search', 'hand shake')
        ->assertSee('portret')
        ->assertDontSee('obkladynka')
        ->set('search', 'nothing like it')
        ->assertSee(__('mediator::media.nothing'));
});

it('finds a file whatever the case of the letters', function () {
    libraryFile('Obkladynka', 'Zahid Sontsia');

    livewire(MediaGrid::class)
        ->set('search', 'oBKLAD')
        ->assertSee('Obkladynka')
        ->set('search', 'zAHID')
        ->assertSee('Obkladynka');
});

it('leaves in the wall only the files of the type it was asked for', function () {
    libraryFile('kartynka');
    libraryDocument('dohovir');

    livewire(MediaGrid::class)
        ->set('type', 'image')
        ->assertSee('kartynka')
        ->assertDontSee('dohovir')
        ->set('type', 'document')
        ->assertSee('dohovir')
        ->assertDontSee('kartynka')
        ->set('type', '')
        ->assertSee('kartynka')
        ->assertSee('dohovir');
});

it('tells the library nothing was put into from one narrowed to nothing', function () {
    livewire(MediaGrid::class)->assertSee(__('mediator::media.empty'));
});

it('uploads several files at once and names each refusal on its own', function () {
    $wall = livewire(MediaGrid::class)
        ->set('files', [
            libraryPicture('pershyi.jpg'),
            UploadedFile::fake()->createWithContent('skript.exe', 'MZ'),
            libraryPicture('druhyi.jpg'),
        ]);

    expect(Media::query()->pluck('name')->all())->toEqualCanonicalizing(['pershyi', 'druhyi']);

    $wall->assertNotified(__('mediator::media.refused.type'))
        ->assertSet('files', []);
});

it('refuses a picture heavier than the library takes', function () {
    config()->set('mediator.ceilings.image', 1024);

    livewire(MediaGrid::class)
        ->set('files', [libraryPicture('velyka.jpg')])
        ->assertNotified(__('mediator::media.refused.weight', ['name' => 'velyka.jpg', 'limit' => 0]));

    expect(Media::query()->count())->toBe(0);
});

it('tells everything the library knows about the file that was opened', function () {
    $file = libraryFile('obkladynka', 'zahid sontsia');

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->assertSet('openId', $file->id)
        ->assertSet('title', 'obkladynka')
        ->assertSet('alt', 'zahid sontsia')
        ->assertSee('1200×800')
        ->assertSee('JPG')
        ->assertSee(Number::fileSize($file->size, precision: 1))
        ->assertSee($file->created_at->format('d.m.Y H:i'));
});

it('writes a new name and a new alt without touching the file itself', function () {
    $file = libraryFile('obkladynka');
    $path = $file->getPathRelativeToRoot();

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->set('title', 'Cover')
        ->set('alt', 'A cover')
        ->call('saveDetails')
        ->assertNotified(__('mediator::media.renamed'));

    $file->refresh();

    expect($file->name)->toBe('Cover')
        ->and($file->alt)->toBe('A cover')
        ->and($file->getPathRelativeToRoot())->toBe($path);

    Storage::disk('public')->assertExists($path);
});

it('takes the alt off when it is written empty', function () {
    $file = libraryFile('obkladynka', 'old words');

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->set('alt', '')
        ->call('saveDetails');

    expect($file->refresh()->alt)->toBeNull();
});

it('puts a new picture behind the open file and keeps its id', function () {
    $file = libraryFile('obkladynka');
    $before = $file->getPathRelativeToRoot();

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->set('replacement', libraryPicture('nova.jpg', 600, 300))
        ->assertNotified(__('mediator::media.replaced'));

    $file->refresh();

    expect(Media::query()->count())->toBe(1)
        ->and($file->width)->toBe(600)
        ->and($file->getPathRelativeToRoot())->not->toBe($before);

    Storage::disk('public')->assertMissing($before);
});

it('walks to the file beside the one that is open', function () {
    $first = libraryFile('pershyi');
    $second = libraryFile('druhyi');
    $third = libraryFile('tretii');

    livewire(MediaGrid::class)
        ->call('open', $second->id)
        ->call('next')
        ->assertSet('openId', $first->id)
        ->call('next')
        ->assertSet('openId', $first->id)
        ->call('previous')
        ->call('previous')
        ->assertSet('openId', $third->id)
        ->call('previous')
        ->assertSet('openId', $third->id);
});

it('walks only along the files the search left', function () {
    $one = libraryFile('lis-1');
    libraryFile('more');
    $three = libraryFile('lis-3');

    livewire(MediaGrid::class)
        ->set('search', 'lis')
        ->call('open', $three->id)
        ->call('next')
        ->assertSet('openId', $one->id);
});

it('wires the keyboard to the walk and to closing the details', function () {
    $file = libraryFile();

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->assertSeeHtml('x-on:keydown.arrow-right.prevent')
        ->assertSeeHtml('x-on:keydown.window.escape')
        ->call('close')
        ->assertSet('openId', null);
});

it('takes the file off the disk when a card is deleted', function () {
    $file = libraryFile();
    $path = $file->getPathRelativeToRoot();

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->call('delete', $file->id)
        ->assertSet('openId', null)
        ->assertNotified(__('mediator::media.deleted', ['count' => 1]));

    expect(Media::query()->count())->toBe(0);
    Storage::disk('public')->assertMissing($path);
});

it('clears out the files that were ticked', function () {
    $keep = libraryFile('zalyshyty');
    $one = libraryFile('odyn');
    $two = libraryFile('dva');

    livewire(MediaGrid::class)
        ->call('toggle', $one->id)
        ->call('toggle', $two->id)
        ->call('toggle', $two->id)
        ->call('toggle', $two->id)
        ->assertSet('chosen', [$one->id, $two->id])
        ->call('deleteChosen')
        ->assertSet('chosen', [])
        ->assertNotified(__('mediator::media.deleted', ['count' => 2]));

    expect(Media::query()->pluck('id')->all())->toBe([$keep->id]);
});

it('forgets what was ticked when the wall is filtered anew', function () {
    $file = libraryFile();

    livewire(MediaGrid::class)
        ->call('toggle', $file->id)
        ->set('search', 'x')
        ->assertSet('chosen', []);
});

it('keeps the mind of the wall out of the hands of the browser', function (string $property, mixed $value) {
    livewire(MediaGrid::class)->set($property, $value);
})->with([
    ['openId', 1],
    ['chosen', [1]],
    ['picking', true],
    ['takes', ['image/png']],
])->throws(CannotUpdateLockedPropertyException::class);

it('opens the wall only to whoever the policy lets look through it', function () {
    Gate::policy(Media::class, ShutPolicy::class);

    livewire(MediaGrid::class)->assertForbidden();
});

it('refuses to delete, rename, replace and upload what the policy forbids', function () {
    $file = libraryFile();

    Gate::policy(Media::class, ReadOnlyPolicy::class);

    livewire(MediaGrid::class)->call('open', $file->id)->call('saveDetails')->assertForbidden();
    livewire(MediaGrid::class)->call('delete', $file->id)->assertForbidden();
    livewire(MediaGrid::class)->call('open', $file->id)->set('replacement', libraryPicture('nova.jpg'))->assertForbidden();
    livewire(MediaGrid::class)->set('files', [libraryPicture('nova.jpg')])->assertForbidden();

    expect(Media::query()->count())->toBe(1);
});

it('does not offer deleting to someone who may not delete', function () {
    $file = libraryFile();

    Gate::policy(Media::class, ClosedPolicy::class);

    livewire(MediaGrid::class)
        ->call('toggle', $file->id)
        ->assertDontSee(__('mediator::media.actions.delete_selected'));
});

it('does nothing with a file the policy keeps this person from', function () {
    $file = libraryFile();

    Gate::policy(Media::class, HidingPolicy::class);

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->assertSet('openId', null)
        ->call('delete', $file->id);

    expect(Media::query()->count())->toBe(1);
});

it('shows only the files of the scope of the project', function () {
    libraryFile('moi');
    libraryFile('chuzhi');

    Mediator\Mediator::scope(fn ($query) => $query->where('name', 'moi'));

    livewire(MediaGrid::class)
        ->assertSee('moi')
        ->assertDontSee('chuzhi');
});

it('stops growing at the ceiling of the wall and moves along the library instead', function () {
    config()->set('mediator.step', 2);
    config()->set('mediator.wall', 4);

    collect(range(1, 7))->each(fn (int $number): Media => libraryFile('kartynka-'.$number));

    livewire(MediaGrid::class)
        ->call('loadMore')
        ->call('loadMore')
        ->assertSee('kartynka-4')
        ->assertDontSee('kartynka-3')
        ->call('further')
        ->assertSet('from', 4)
        ->assertSee('kartynka-3')
        ->call('back')
        ->assertSet('from', 0);
});

it('narrows the wall to the kinds the field that opened the library takes', function () {
    libraryFile('kartynka');
    libraryDocument('dohovir');

    livewire(MediaGrid::class, ['picking' => true, 'takes' => ['application/pdf']])
        ->assertSee('dohovir')
        ->assertDontSee('kartynka');
});

it('refuses a file of a kind the field does not take', function () {
    livewire(MediaGrid::class, ['picking' => true, 'takes' => ['application/pdf']])
        ->set('files', [libraryPicture('nova.jpg')])
        ->assertNotified(__('mediator::media.refused.type'))
        ->assertNotDispatched('media-chosen');

    expect(Media::query()->count())->toBe(0);
});

it('takes a card of the wall for the file itself while a field waits for one', function () {
    $file = libraryFile();

    livewire(MediaGrid::class, ['picking' => true])
        ->assertSeeHtml('wire:click="choose('.$file->id.')"')
        ->call('choose', $file->id)
        ->assertDispatched('media-chosen', id: $file->id);
});

it('takes a card of the wall for a tick while several files are gathered', function () {
    $one = libraryFile('odyn');
    $two = libraryFile('dva');

    livewire(MediaGrid::class, ['picking' => true, 'many' => true])
        ->assertSeeHtml('wire:click="toggle('.$one->id.')"')
        ->call('chooseMany')
        ->assertNotDispatched('media-chosen')
        ->call('toggle', $two->id)
        ->call('toggle', $one->id)
        ->call('chooseMany')
        ->assertDispatched('media-chosen', ids: [$two->id, $one->id]);
});

it('keeps the ticked files while the editor looks for the next one', function () {
    $file = libraryFile();

    livewire(MediaGrid::class, ['picking' => true, 'many' => true])
        ->call('toggle', $file->id)
        ->set('search', 'x')
        ->assertSet('chosen', [$file->id]);
});

it('hands over a file uploaded while choosing without asking for it to be chosen again', function () {
    $wall = livewire(MediaGrid::class, ['picking' => true])
        ->set('files', [libraryPicture('nova.jpg')]);

    $wall->assertDispatched('media-chosen', id: Media::query()->first()->id);
});

it('ticks a file uploaded while several are gathered rather than handing it over alone', function () {
    livewire(MediaGrid::class, ['picking' => true, 'many' => true])
        ->set('files', [libraryPicture('nova.jpg')])
        ->assertSet('chosen', [Media::query()->first()->id])
        ->assertNotDispatched('media-chosen');
});

it('shuts a wall opened to choose a file to whoever the policy keeps out of the library', function () {
    libraryFile();

    Gate::policy(Media::class, ShutPolicy::class);

    livewire(MediaGrid::class, ['picking' => true])->assertForbidden();
});

it('hands over no file the policy hides, out of scope or of a kind the wall does not take', function () {
    $secret = libraryFile('secret');
    $plain = libraryFile('plain');
    $document = libraryDocument();

    Gate::policy(Media::class, SelectivePolicy::class);

    livewire(MediaGrid::class, ['picking' => true, 'takes' => ['image/jpeg']])
        ->call('choose', $secret->id)
        ->call('choose', $document->id)
        ->assertNotDispatched('media-chosen')
        ->call('choose', $plain->id)
        ->assertDispatched('media-chosen', id: $plain->id);

    Mediator\Mediator::scope(fn ($query) => $query->where('name', 'plain'));

    livewire(MediaGrid::class, ['picking' => true])
        ->call('choose', $document->id)
        ->assertNotDispatched('media-chosen');
});

it('ticks no file the policy hides', function () {
    $secret = libraryFile('secret');
    $plain = libraryFile('plain');

    Gate::policy(Media::class, SelectivePolicy::class);

    livewire(MediaGrid::class, ['picking' => true, 'many' => true])
        ->call('toggle', $secret->id)
        ->call('toggle', $plain->id)
        ->assertSet('chosen', [$plain->id])
        ->call('chooseMany')
        ->assertDispatched('media-chosen', ids: [$plain->id]);
});

it('lists, counts, walks and deletes only the files the policy lets this person see', function () {
    libraryFile('secret');
    $plain = libraryFile('plain');
    $other = libraryFile('other');

    Gate::policy(Media::class, SelectivePolicy::class);

    $secret = Media::query()->where('name', 'secret')->first();

    livewire(MediaGrid::class)
        ->assertDontSeeHtml('wire:key="file-'.$secret->id.'"')
        ->assertSee('plain')
        ->assertDontSee('secret')
        ->call('open', $plain->id)
        ->call('next')
        ->assertSet('openId', $plain->id)
        ->call('previous')
        ->assertSet('openId', $other->id)
        ->call('toggle', $secret->id)
        ->call('deleteChosen');

    expect(Media::query()->count())->toBe(3);
});

it('writes the address copied to the clipboard as a script value rather than as text', function () {
    $file = libraryFile();

    $file->forceFill(['file_name' => "x');alert(1);('.jpg"])->save();

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->assertDontSeeHtml("alert(1);('")
        ->assertSeeHtml('navigator.clipboard.writeText(');
});

it('speaks the language the application speaks', function () {
    libraryFile();
    app()->setLocale('uk');

    livewire(MediaGrid::class)->assertSee(__('mediator::media.types.all'))->assertSee('Усі файли');
});

it('hides a file a Gate before hook denies from the wall and from picking', function () {
    $secret = libraryFile('secret');
    $plain = libraryFile('plain');

    Gate::before(fn ($user, string $ability, array $arguments) => $ability === 'view' && ($arguments[0] ?? null) instanceof Media && $arguments[0]->name === 'secret' ? false : null);

    livewire(MediaGrid::class)
        ->assertSee('plain')
        ->assertDontSee('secret')
        ->call('open', $secret->id)
        ->assertSet('openId', null);

    livewire(MediaGrid::class, ['picking' => true, 'many' => true])
        ->call('choose', $secret->id)
        ->assertNotDispatched('media-chosen')
        ->call('toggle', $secret->id)
        ->assertSet('chosen', [])
        ->call('toggle', $plain->id)
        ->assertSet('chosen', [$plain->id]);
});

function crowdedLibrary(int $count, array $secrets = []): void
{
    $library = MediaLibrary::current();
    $now = now()->toDateTimeString();

    foreach (array_chunk(range(1, $count), 100) as $numbers) {
        Media::query()->insert(array_map(fn (int $number): array => [
            'model_type' => $library->getMorphClass(),
            'model_id' => $library->getKey(),
            'uuid' => (string) Str::uuid(),
            'collection_name' => MediaLibrary::COLLECTION,
            'name' => in_array($number, $secrets, true) ? 'secret' : 'file-'.$number,
            'file_name' => 'file-'.$number.'.jpg',
            'mime_type' => 'image/jpeg',
            'disk' => 'public',
            'size' => 1,
            'manipulations' => '[]',
            'custom_properties' => '[]',
            'generated_conversions' => '[]',
            'responsive_images' => '[]',
            'order_column' => $number,
            'created_at' => $now,
            'updated_at' => $now,
        ], $numbers));
    }
}

function hydrations(Closure $work): int
{
    $count = 0;

    Event::listen('eloquent.retrieved: '.Media::class, function () use (&$count): void {
        $count++;
    });

    $work();

    return $count;
}

it('renders a page of a large library without hydrating the whole library', function () {
    crowdedLibrary(500);

    $wall = null;
    $hydrated = hydrations(function () use (&$wall) {
        $wall = livewire(MediaGrid::class);
    });

    $wall->assertSee('file-500')->assertDontSee('file-400');

    expect($hydrated)->toBeLessThanOrEqual(30);
});

it('lets a policy say what a person may see as a query and pages through it in the database', function () {
    crowdedLibrary(500, [500, 499]);

    Gate::policy(Media::class, QueryPolicy::class);

    $wall = null;
    $hydrated = hydrations(function () use (&$wall) {
        $wall = livewire(MediaGrid::class);
    });

    $wall->assertSee('file-498')->assertDontSee('secret')->assertDontSee('file-470');

    expect($hydrated)->toBeLessThanOrEqual(30);
});

it('counts what is left in the library without the files a policy hides', function () {
    config()->set('mediator.step', 2);
    config()->set('mediator.wall', 2);

    crowdedLibrary(6, [6, 4]);

    Gate::policy(Media::class, QueryPolicy::class);

    livewire(MediaGrid::class)
        ->assertSee('file-5')
        ->assertSee('file-3')
        ->assertDontSee('secret')
        ->assertSee(__('mediator::media.older', ['count' => 2]));
});

it('still hides what a policy denies when the policy overrides only view', function (string $policy) {
    libraryFile('secret');
    libraryFile('plain');
    libraryFile('other');

    Gate::policy(Media::class, $policy);

    livewire(MediaGrid::class)
        ->assertSee('plain')
        ->assertSee('other')
        ->assertDontSee('secret');
})->with([
    'view only' => ViewOnlyPolicy::class,
    'before not paired with a scope' => BeforePolicy::class,
]);

it('walks past a file a policy that overrides only view hides', function () {
    $first = libraryFile('first');
    libraryFile('secret');
    $last = libraryFile('last');

    Gate::policy(Media::class, ViewOnlyPolicy::class);

    livewire(MediaGrid::class)
        ->call('open', $last->id)
        ->call('next')
        ->assertSet('openId', $first->id);
});

it('pages a large library in the database while a Gate before hook is present and still hides what it denies', function () {
    crowdedLibrary(500, [500]);

    Gate::before(fn ($user, string $ability, array $arguments) => $ability === 'view' && ($arguments[0] ?? null) instanceof Media && $arguments[0]->name === 'secret' ? false : null);

    $wall = null;
    $hydrated = hydrations(function () use (&$wall) {
        $wall = livewire(MediaGrid::class);
    });

    $wall->assertSee('file-499')->assertDontSee('secret')->assertDontSee('file-470');

    expect($hydrated)->toBeLessThanOrEqual(30);
});

it('offers the upload only to those who may add files', function () {
    livewire(MediaGrid::class)->assertSeeHtml('wire:model="files"')->assertSeeHtml('$refs.picker.click()');

    Gate::policy(Media::class, ReadOnlyPolicy::class);

    livewire(MediaGrid::class)->assertDontSeeHtml('wire:model="files"')->assertDontSeeHtml('$refs.picker.click()')->assertDontSee(__('mediator::media.empty'))->assertSee(__('mediator::media.bare'));
});

it('offers saving and replacing only to those who may change the file', function () {
    $file = libraryFile();

    livewire(MediaGrid::class)->call('open', $file->id)->assertSeeHtml('wire:click="saveDetails"')->assertSeeHtml('wire:model="replacement"');

    Gate::policy(Media::class, ReadOnlyPolicy::class);

    livewire(MediaGrid::class)->call('open', $file->id)->assertSee($file->name)->assertDontSeeHtml('wire:click="saveDetails"')->assertDontSeeHtml('wire:model="replacement"');
});

it('tells the editor when the disk does not take a file', function (Closure $fails) {
    $file = libraryFile();
    $disk = Storage::disk('public');
    $broken = Mockery::mock($disk);
    $fails($broken->shouldReceive('put', 'putFileAs'));
    Storage::set('public', $broken);

    livewire(MediaGrid::class)->set('files', [libraryPicture('nova.jpg')])->assertNotified(__('mediator::media.refused.disk'));
    livewire(MediaGrid::class)->call('open', $file->id)->set('replacement', libraryPicture('nova.jpg'))->assertNotified(__('mediator::media.refused.disk'));

    expect(Media::query()->count())->toBe(1)->and($disk->exists($file->fresh()->getPathRelativeToRoot()))->toBeTrue();
})->with([
    'answers false' => [fn ($call) => $call->andReturn(false)],
    'throws' => [fn ($call) => $call->andThrow(UnableToWriteFile::atLocation('media'))],
]);

it('marks the files that already stand in the field', function () {
    [$one, $two] = [libraryFile('odyn'), libraryFile('dva')];

    $wall = livewire(MediaGrid::class, ['picking' => true, 'standing' => [$one->id]]);

    expect(substr_count($wall->html(), __('mediator::media.already')))->toBe(1);
    livewire(MediaGrid::class)->assertDontSee(__('mediator::media.already'));
});
