<?php

namespace Mediator\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ServiceProvider;
use Mediator\MediatorServiceProvider;

class Install extends Command
{
    protected $signature = 'mediator:install';

    protected $description = 'Publish the config and the migrations of the media library';

    public function handle(Filesystem $files): int
    {
        $this->callSilently('vendor:publish', ['--tag' => 'mediator-config']);

        if (! $this->published($files, 'create_media_table')) {
            $this->callSilently('vendor:publish', ['--tag' => 'medialibrary-migrations']);
        }

        foreach (ServiceProvider::pathsToPublish(MediatorServiceProvider::class, 'mediator-migrations') as $from => $to) {
            if (! $this->published($files, basename($from, '.php'))) {
                $files->ensureDirectoryExists(dirname($to));
                $files->copy($from, $to);
            }
        }

        $this->components->info('Published. Run php artisan migrate when you are ready.');

        return self::SUCCESS;
    }

    private function published(Filesystem $files, string $name): bool
    {
        return $files->glob(database_path('migrations/*_'.$name.'.php')) !== [];
    }
}
