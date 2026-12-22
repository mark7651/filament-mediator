<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

function publishedMigrations(string $name): array
{
    return File::glob(database_path('migrations/*_'.$name.'.php'));
}

afterEach(function () {
    @unlink(config_path('mediator.php'));

    foreach (['create_mediator_libraries_table', 'create_mediator_places_table', 'create_media_table'] as $name) {
        File::delete(publishedMigrations($name));
    }
});

it('publishes the config and the migrations of the library and of spatie', function () {
    $this->artisan('mediator:install')->assertSuccessful();

    expect(config_path('mediator.php'))->toBeFile()
        ->and(publishedMigrations('create_mediator_libraries_table'))->toHaveCount(1)
        ->and(publishedMigrations('create_mediator_places_table'))->toHaveCount(1)
        ->and(publishedMigrations('create_media_table'))->toHaveCount(1);
});

it('puts the media table of spatie before the places that point at it', function () {
    $this->artisan('mediator:install')->assertSuccessful();

    $names = array_map('basename', [
        ...publishedMigrations('create_media_table'),
        ...publishedMigrations('create_mediator_places_table'),
    ]);

    $sorted = $names;
    sort($sorted);

    expect($sorted)->toBe($names);
});

it('runs nothing and touches no table', function () {
    Schema::dropIfExists('mediator_libraries');

    $this->artisan('mediator:install')->assertSuccessful();

    expect(Schema::hasTable('mediator_libraries'))->toBeFalse()
        ->and(Schema::hasTable('media'))->toBeTrue();
});

it('leaves what a project already holds where it is', function () {
    $this->artisan('mediator:install')->assertSuccessful();

    file_put_contents(config_path('mediator.php'), '<?php return ["edited" => true];');

    $this->artisan('mediator:install')->assertSuccessful();

    expect(require config_path('mediator.php'))->toBe(['edited' => true])
        ->and(publishedMigrations('create_mediator_libraries_table'))->toHaveCount(1)
        ->and(publishedMigrations('create_media_table'))->toHaveCount(1);
});

it('does not publish the media table of spatie where the project has one', function () {
    $own = database_path('migrations/2020_01_01_000000_create_media_table.php');
    file_put_contents($own, '<?php return null;');

    $this->artisan('mediator:install')->assertSuccessful();

    expect(publishedMigrations('create_media_table'))->toBe([$own]);
});

it('publishes only the migration that is missing', function () {
    $this->artisan('mediator:install')->assertSuccessful();
    $kept = publishedMigrations('create_mediator_libraries_table')[0];
    $old = database_path('migrations/2020_01_01_000000_create_mediator_libraries_table.php');
    rename($kept, $old);
    File::delete(publishedMigrations('create_mediator_places_table'));

    $this->artisan('mediator:install')->assertSuccessful();

    expect(publishedMigrations('create_mediator_libraries_table'))->toBe([$old])
        ->and(publishedMigrations('create_mediator_places_table'))->toHaveCount(1);
});
