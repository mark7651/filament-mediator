# Filament Mediator

A media library for Filament 5 panels, built on [spatie/laravel-medialibrary](https://github.com/spatie/laravel-medialibrary). One plugin registration brings:

- a library page where files are uploaded, searched, described, replaced and deleted,
- a picker field that lets a record hold one or several library files,
- a picture button for the rich editor that inserts a library file into a text,
- a record of every place a file is used, so a used file cannot be deleted by accident.

English and Ukrainian are included.

## Requirements

- PHP 8.3 or newer
- Laravel 13
- Filament 5.7 or newer
- Livewire 4.4 or newer
- spatie/laravel-medialibrary 11
- the GD or Imagick PHP extension, which spatie/image uses to draw pictures

## Installation

```bash
composer require mark7651/filament-mediator
php artisan mediator:install
php artisan migrate
php artisan filament:assets
```

`mediator:install` publishes the config file (`config/mediator.php`), the two migrations of the package and, when you do not have it yet, the migration of spatie's `media` table. It does not run anything: you decide when the tables are created. Running it again publishes nothing twice.

The package ships its own media model, which extends spatie's. Tell spatie to use it in `config/media-library.php`. Publish that file first with `php artisan vendor:publish --tag=medialibrary-config` if you do not have it:

```php
'media_model' => Mediator\Models\Media::class,
```

Without this line an upload stops with an error that names the missing setting.

Files go to the disk named in `mediator.disk`, which is `public` unless the `MEDIATOR_DISK` environment variable says otherwise. The `FILESYSTEM_DISK` of your app is not used, because a fresh Laravel app sets it to `local`, which the browser cannot reach. Make sure `APP_URL` matches the address you open the panel on, and run `php artisan storage:link` once when the disk is `public`.

Livewire refuses any upload above 12 MB before the library sees it. To let files up to the limits in `mediator.ceilings` through, raise its rule in `config/livewire.php` (publish it with `php artisan livewire:config`), and keep `upload_max_filesize` and `post_max_size` in `php.ini` above it:

```php
'temporary_file_upload' => [
    'rules' => ['required', 'file', 'max:102400'],
],
```

Register the plugin on the panel that gets the library:

```php
use Mediator\Filament\MediatorPlugin;

$panel->plugin(
    MediatorPlugin::make()
        ->navigationGroup('Content')
        ->navigationIcon('heroicon-o-photo')
        ->navigationSort(3),
);
```

All three navigation options are optional. The group may also be a closure, which is useful when the name is translated. The default icon is `heroicon-o-photo`.

The plugin adds the library page (at `/media` inside the panel) and the styles it needs. Nothing has to be added to your own theme build.

## The library page

Files are shown as a grid of thumbnails that loads more as you scroll. You can:

- drop several files on the page, or use the upload button,
- search by name and alt text,
- filter by type (images, video, audio, documents) and by files that are used nowhere,
- open a file to see its preview, size, sides, type, date and the places it is used,
- change the name and the alt text, replace the file with a new upload (the id, and so every place it is used, stays valid), copy its address, download it,
- go to the next or previous file with the buttons or the arrow keys,
- delete one file or several. Used files are refused and named.

A file over the size limit, or of a type the library does not take, is refused with a message that names it. The good files of the same drop are still stored.

## The picker field

Add the trait to every model that holds files. The host table needs no new columns. A form with the field on a model without the trait fails with an error that names the model.

```php
use Illuminate\Database\Eloquent\Model;
use Mediator\Concerns\HasMediatorFiles;

class Post extends Model
{
    use HasMediatorFiles;
}
```

Use the field in a form:

```php
use Mediator\Filament\Forms\MediaField;

MediaField::make('cover'),
MediaField::make('icon')->takes(['image/svg+xml', 'image/png']),
MediaField::make('gallery')->multiple(),
```

- The field name is a label for the use, not a column. Nothing is written to the model's own table.
- `takes()` limits the field to a list of mime types. With no list the field takes every type the library takes. The picker modal shows only files of those types, and a file of another type is refused when the form is saved.
- `multiple()` allows several files and keeps their order.
- Inside a `Repeater` the field needs `->relationship()`, so that every item is a record of its own. Items kept as JSON share one record and one field name, and the last one would win.
- A file uploaded inside the picker is chosen right away.
- Chosen files are saved as place rows when the record is saved.

Read the files in your code or API:

```php
$post->file('cover');
$post->files('gallery');
```

`file()` returns one media or `null`. `files()` returns the media in the saved order. Each media has `url`, `thumbnail_url`, `large_url`, `width`, `height`, `alt` and `pretty_name`.

For a list of records, load the places with them, so that no query runs per record:

```php
$posts = Post::query()->with('places.media')->get();
```

Place rows are removed when the record is deleted. A soft-deleted record keeps them, so restoring it brings its files back. They are removed when the record is force-deleted.

Form filling: the field loads its chosen files from the record when the form is filled with the record's attributes. On a Filament `EditRecord` page this already happens. In your own Livewire form, fill it with `$this->form->fill($record->attributesToArray())`. A bare `$this->form->fill()` shows the field empty.

## The rich editor

Add the plugin to a `RichEditor`:

```php
use Filament\Forms\Components\RichEditor;
use Mediator\Filament\Forms\MediaImagePlugin;

RichEditor::make('body')
    ->plugins([MediaImagePlugin::make()])
    ->toolbarButtons([['bold', 'italic', 'link'], ['image']]),
```

The `image` button opens the library. The picture is inserted with its address, size, alt text and a `data-media-id` attribute. On save, the pictures found in the text are saved as place rows under the field name of the editor, so a picture in a text counts as a use and protects the file from deletion.

Both content formats work: the default HTML string and `->json()`. Content is parsed on save and written again from what was parsed, and it is checked against the library, so a hand-made `data-media-id` or a picture the user may not see is not kept. The cleaning is added to every `RichEditor` of the app and a `mutateDehydratedStateUsing` of your own does not replace it. The place sync uses `saveRelationshipsBeforeChildrenUsing`: if you set your own on an editor with this plugin, call `Mediator\Filament\Forms\MediaImagePlugin::sync($component, $record)` in it.

Render the text on the front end with Filament's renderer, with the plugin, so the picture addresses stay current:

```php
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Mediator\Filament\Forms\MediaImagePlugin;

RichContentRenderer::make($post->body)
    ->plugins([MediaImagePlugin::make()])
    ->toHtml();
```

The model must use the trait so the places can be saved.

## Places and delete protection

The table `mediator_places` holds one row for every use of a file: the file, the record that holds it, the field name and the position. The other table of the package, `mediator_libraries`, holds the single row the files belong to. Usage counts, the "unused" filter and the delete refusal all read it. Deleting a file at the database level removes its rows.

A used file cannot be deleted from the library. The refusal names the records, and a record the current user may open links to its edit page. A bulk delete deletes the unused files and names the used ones that were left.

## Prepared images

Every JPEG, PNG and WebP upload is checked and prepared:

- the picture is turned upright by its EXIF orientation,
- a picture longer than `pictures.longest_side` is scaled down,
- a picture that is already upright, small enough and of the target type is stored byte for byte, with no re-encoding,
- EXIF, XMP, IPTC and comment metadata is stripped losslessly from every stored raster picture (the ICC profile is kept),
- SVG files are sanitised, so scripts are removed,
- a picture above `pictures.max_pixels` or one that cannot be read is refused.

Three conversions are made for pictures, `thumbnail`, `large` and `webp`, from `mediator.conversions`.

## Config

Publish it with `php artisan mediator:install`. The keys:

| Key | Meaning |
| --- | --- |
| `model` | The media model. Must be `Mediator\Models\Media` or a class that extends it. |
| `policy` | The policy class used for the media model. |
| `types` | Allowed mime types and the extension each is stored with. |
| `step` | How many files the grid loads at a time. |
| `wall` | How many files the grid keeps on screen before it pages. |
| `disk` | The disk files are stored on. |
| `directory` | The directory on the disk. Files go to `directory/Y/m/{id}/`. |
| `temporary_directory` | Where upload scratch files go. `null` is the system temp directory. |
| `ceilings` | Size limits in bytes, `image` and `default`. |
| `pictures.longest_side` | Longest side in pixels after preparation. |
| `pictures.quality` | Quality of drawn pictures and conversions. |
| `pictures.redraw` | `null` keeps the type. `jpg`, `png` or `webp` redraws every picture to that type. |
| `pictures.max_pixels` | Refuse a picture with more pixels than this. With Imagick every frame of an animated GIF counts. |
| `conversions` | The width, height and fit of each conversion. |

File visibility comes from the disk's own config in `config/filesystems.php`. Search matches the name and the alt text with `LIKE`. It ignores case, except that SQLite does so for Latin letters only.

## Policy

The library uses a policy with `viewAny`, `view`, `create`, `update`, `delete` and `deleteAny`. The default is `Mediator\Policies\MediaPolicy`, which allows everything for files that belong to the library and denies any media row it does not own. Swap it in the config:

```php
'policy' => App\Policies\LibraryPolicy::class,
```

Extend the default to keep the ownership check.

A policy is checked per file, which cannot be paged in SQL. To keep a large library fast, a policy may also declare the query form of `view`:

```php
public function scopeView(User $user, Builder $query): void
{
    $query->where('team_id', $user->team_id);
}
```

`scopeView` is trusted only when the same class declares `view` and `scopeView` (and `before`, if it has one). The two must agree. If you write your own `view` and do not pair it with a `scopeView` in the same class, the grid checks `view` on every file in scope, which is slow on a large library. `view` is always checked again on each rendered page.

`Gate::before` and `Gate::after` hooks, for example those of spatie/laravel-permission, are honoured: the grid still pages in SQL and checks `view` through the Gate on each page. A page can therefore come back with fewer files than a full page, and a count can include files a hook hides. A grant from a hook does not widen a `scopeView`: files outside the scope stay hidden.

## Scope and filling hooks

For a multi-tenant app, limit which files a request sees and fill extra columns on new rows. Call these in a service provider or a middleware:

```php
use Illuminate\Http\UploadedFile;
use Mediator\Mediator;

Mediator::scope(fn ($query) => $query->where('team_id', auth()->user()->team_id));

Mediator::filling(fn (array $attributes, UploadedFile $file): array => [
    'team_id' => auth()->user()->team_id,
]);
```

The scope applies to the library page, the picker and the editor. The filling hook runs when a file is stored and when it is replaced. Pass `null` to remove either hook. `Mediator::unscoped()` returns the library files without your scope.

## Translations and views

```bash
php artisan vendor:publish --tag=mediator-translations
php artisan vendor:publish --tag=mediator-views
```

The language follows the app locale. Copy a language folder to add a new one. Published files go to `lang/vendor/mediator` and `resources/views/vendor/mediator`.

## Updating

Fixes within version 1 arrive with `composer update mark7651/filament-mediator`. Run `php artisan filament:assets` and `php artisan migrate` after an update if the release notes say so.

## From version 0

There is no upgrade path from 0.x. Version 1 uses spatie's `media` table and its own places table, drops Glide and its thumbnail route, and does not read the tables of version 0. Install it in a fresh project, or move your files by hand.

## License

MIT.
