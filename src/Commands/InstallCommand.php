<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Commands;

use Coolsam\FilamentGrid\FilamentGridServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

#[AsCommand(name: 'filament-grid:install')]
class InstallCommand extends Command
{
    private const PREFERENCES_KEY = 'FILAMENT_GRID_PREFERENCES';

    /**
     * @var list<string>
     */
    private const DRIVERS = ['local', 'database'];

    protected $signature = 'filament-grid:install
                            {--force : Overwrite published config and migration files}
                            {--no-migrate : Skip running migrations}
                            {--preferences= : Set FILAMENT_GRID_PREFERENCES to local or database}';

    protected $description = 'Publish Filament Grid assets, config, preferences, and migrations';

    public function handle(): int
    {
        $driver = $this->preferencesOption();

        if ($driver !== null && ! in_array($driver, self::DRIVERS, true)) {
            $this->components->error('The --preferences option must be local or database.');

            return self::FAILURE;
        }

        $tags = self::publishTags();
        $registered = ServiceProvider::publishableGroups();

        foreach ($tags as $tag) {
            if (! in_array($tag, $registered, true)) {
                $this->components->error("Publish tag [{$tag}] is not registered.");

                return self::FAILURE;
            }
        }

        $exitCode = $this->runCommandStep('filament:assets');

        if ($exitCode !== self::SUCCESS) {
            return $exitCode;
        }

        $summary = ['Published Filament assets'];

        foreach ($tags as $tag) {
            $arguments = ['--tag' => $tag];

            if ($this->overwritePublishedFiles()) {
                $arguments['--force'] = true;
            }

            $exitCode = $this->runCommandStep('vendor:publish', $arguments);

            if ($exitCode !== self::SUCCESS) {
                return $exitCode;
            }

            $summary[] = "Published {$tag}";
        }

        $environmentSummary = $this->writePreferencesEnv($driver);

        if ($environmentSummary === null) {
            return self::FAILURE;
        }

        $summary[] = $environmentSummary;

        if ($this->skipMigrations()) {
            $summary[] = 'Skipped migrations';
        } else {
            // --force skips the production confirmation. It does not refresh the database.
            $exitCode = $this->runCommandStep('migrate', ['--force' => true]);

            if ($exitCode !== self::SUCCESS) {
                return $exitCode;
            }

            $summary[] = 'Ran migrations';
        }

        $this->components->bulletList($summary);
        $this->components->info('Filament Grid installed.');

        return self::SUCCESS;
    }

    /**
     * Tags from Spatie's hasConfigFile() and hasMigration(): {package}-config and {package}-migrations.
     *
     * @return list<string>
     */
    public static function publishTags(): array
    {
        $name = FilamentGridServiceProvider::$name;

        return [
            $name . '-config',
            $name . '-migrations',
        ];
    }

    /**
     * Merge FILAMENT_GRID_PREFERENCES into env file contents.
     *
     * A null driver leaves an existing key unchanged and uses local when the key is absent.
     * Unrelated lines, including a longer key or a commented line, are left as they are.
     *
     * @param  'local'|'database'|null  $driver
     * @return array{contents: string, summary: string}
     */
    public static function applyPreferencesEnv(string $contents, ?string $driver): array
    {
        $pattern = '/^[ \t]*' . self::PREFERENCES_KEY . '[ \t]*=[^\r\n]*/m';
        $exists = preg_match($pattern, $contents) === 1;

        if ($exists && $driver === null) {
            return [
                'contents' => $contents,
                'summary' => 'Left existing ' . self::PREFERENCES_KEY . ' in .env',
            ];
        }

        $value = $driver ?? 'local';
        $line = self::PREFERENCES_KEY . '=' . $value;

        if ($exists) {
            $updated = preg_replace($pattern, $line, $contents);

            if (! is_string($updated)) {
                throw new RuntimeException('Could not update ' . self::PREFERENCES_KEY . ' in the environment file.');
            }

            return [
                'contents' => $updated,
                'summary' => 'Set ' . self::PREFERENCES_KEY . '=' . $value . ' in .env',
            ];
        }

        $newline = str_contains($contents, "\r\n") ? "\r\n" : "\n";
        $prefix = ($contents !== '' && ! str_ends_with($contents, "\n")) ? $newline : '';

        return [
            'contents' => $contents . $prefix . $line . $newline,
            'summary' => 'Added ' . self::PREFERENCES_KEY . '=' . $value . ' to .env',
        ];
    }

    /**
     * @param  'local'|'database'|null  $driver
     */
    protected function writePreferencesEnv(?string $driver): ?string
    {
        $path = $this->environmentFilePath();

        if (is_file($path)) {
            $contents = file_get_contents($path);

            if ($contents === false) {
                $this->components->error("Could not read the environment file at [{$path}].");

                return null;
            }
        } else {
            $contents = '';
        }

        try {
            $result = self::applyPreferencesEnv($contents, $driver);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return null;
        }

        if ($result['contents'] !== $contents && file_put_contents($path, $result['contents']) === false) {
            $this->components->error("Could not write the environment file at [{$path}].");

            return null;
        }

        return $result['summary'];
    }

    protected function environmentFilePath(): string
    {
        $app = $this->laravel;

        if ($app instanceof Application) {
            return $app->environmentFilePath();
        }

        return base_path('.env');
    }

    protected function preferencesOption(): ?string
    {
        $value = $this->option('preferences');

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    protected function overwritePublishedFiles(): bool
    {
        return (bool) $this->option('force');
    }

    protected function skipMigrations(): bool
    {
        return (bool) $this->option('no-migrate');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function runCommandStep(string $command, array $arguments = []): int
    {
        try {
            return $this->call($command, $arguments);
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
