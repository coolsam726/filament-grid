<?php

declare(strict_types=1);

use Coolsam\FilamentGrid\Commands\InstallCommand;
use Coolsam\FilamentGrid\FilamentGridServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

it('registers the install command and the config and migration publish tags', function () {
    $command = Artisan::all()['filament-grid:install'] ?? null;

    expect($command)->toBeInstanceOf(InstallCommand::class);

    $definition = $command->getDefinition();

    expect($definition->hasOption('force'))->toBeTrue()
        ->and($definition->hasOption('no-migrate'))->toBeTrue()
        ->and($definition->hasOption('preferences'))->toBeTrue()
        ->and(InstallCommand::publishTags())->toBe([
            'filament-grid-config',
            'filament-grid-migrations',
        ]);

    $groups = ServiceProvider::publishableGroups();

    expect($groups)->toContain('filament-grid-config')
        ->and($groups)->toContain('filament-grid-migrations');

    $config = ServiceProvider::pathsToPublish(FilamentGridServiceProvider::class, 'filament-grid-config');
    $migrations = ServiceProvider::pathsToPublish(FilamentGridServiceProvider::class, 'filament-grid-migrations');

    expect($config)->not->toBeEmpty()
        ->and(array_key_first($migrations))->toContain('create_filament_grid_preferences_table');
});

it('merges the preferences env key without rewriting unrelated lines', function () {
    $original = "APP_NAME=Demo\nFILAMENT_GRID_PREFERENCES_EXTRA=no\n# FILAMENT_GRID_PREFERENCES=database\n";

    $added = InstallCommand::applyPreferencesEnv($original, null);

    expect($added['contents'])->toBe($original . "FILAMENT_GRID_PREFERENCES=local\n")
        ->and($added['summary'])->toBe('Added FILAMENT_GRID_PREFERENCES=local to .env');

    $kept = InstallCommand::applyPreferencesEnv($added['contents'], null);

    expect($kept['contents'])->toBe($added['contents'])
        ->and($kept['summary'])->toBe('Left existing FILAMENT_GRID_PREFERENCES in .env');

    $updated = InstallCommand::applyPreferencesEnv(
        "APP_NAME=Demo\nFILAMENT_GRID_PREFERENCES = local\nMAIL_MAILER=smtp\n",
        'database',
    );

    expect($updated['contents'])->toBe("APP_NAME=Demo\nFILAMENT_GRID_PREFERENCES=database\nMAIL_MAILER=smtp\n")
        ->and($updated['summary'])->toBe('Set FILAMENT_GRID_PREFERENCES=database in .env');

    $crlf = "APP_NAME=Demo\r\nAPP_ENV=local\r\n";

    expect(InstallCommand::applyPreferencesEnv($crlf, null)['contents'])
        ->toBe("APP_NAME=Demo\r\nAPP_ENV=local\r\nFILAMENT_GRID_PREFERENCES=local\r\n");
});

it('runs assets, publish, env, and migrate in order', function () {
    $directory = filamentGridTemporaryEnv("APP_NAME=Demo\n");

    try {
        $result = filamentGridRunInstall($directory, []);

        expect($result['status'])->toBe(0)
            ->and($result['calls'])->toBe([
                ['filament:assets', []],
                ['vendor:publish', ['--tag' => 'filament-grid-config']],
                ['vendor:publish', ['--tag' => 'filament-grid-migrations']],
                ['migrate', ['--force' => true]],
            ])
            ->and(file_get_contents($directory . '/.env'))->toBe("APP_NAME=Demo\nFILAMENT_GRID_PREFERENCES=local\n")
            ->and($result['output'])->toContain('Filament Grid installed');
    } finally {
        filamentGridRemoveEnv($directory);
    }
});

it('overwrites published files only when force is set and can skip migrate', function () {
    $directory = filamentGridTemporaryEnv("APP_NAME=Demo\nFILAMENT_GRID_PREFERENCES=database\n");

    try {
        $result = filamentGridRunInstall($directory, [
            '--force' => true,
            '--no-migrate' => true,
            '--preferences' => 'local',
        ]);

        expect($result['status'])->toBe(0)
            ->and($result['calls'])->toBe([
                ['filament:assets', []],
                ['vendor:publish', ['--tag' => 'filament-grid-config', '--force' => true]],
                ['vendor:publish', ['--tag' => 'filament-grid-migrations', '--force' => true]],
            ])
            ->and(file_get_contents($directory . '/.env'))->toBe("APP_NAME=Demo\nFILAMENT_GRID_PREFERENCES=local\n");
    } finally {
        filamentGridRemoveEnv($directory);
    }
});

it('leaves an existing preferences key when the option is omitted', function () {
    $directory = filamentGridTemporaryEnv("APP_NAME=Demo\nFILAMENT_GRID_PREFERENCES=database\nAPP_DEBUG=true\n");

    try {
        $result = filamentGridRunInstall($directory, ['--no-migrate' => true]);

        expect($result['status'])->toBe(0)
            ->and(file_get_contents($directory . '/.env'))->toBe("APP_NAME=Demo\nFILAMENT_GRID_PREFERENCES=database\nAPP_DEBUG=true\n");
    } finally {
        filamentGridRemoveEnv($directory);
    }
});

it('returns the sub-command exit code and stops when a step fails', function () {
    $directory = filamentGridTemporaryEnv("APP_NAME=Demo\n");

    try {
        $result = filamentGridRunInstall($directory, [], function (string $command): int {
            return $command === 'filament:assets' ? 7 : 0;
        });

        expect($result['status'])->toBe(7)
            ->and($result['calls'])->toBe([
                ['filament:assets', []],
            ])
            ->and(file_get_contents($directory . '/.env'))->toBe("APP_NAME=Demo\n");
    } finally {
        filamentGridRemoveEnv($directory);
    }
});

it('rejects an unknown preferences driver before publishing', function () {
    $config = config_path('filament-grid.php');
    $existed = is_file($config);

    $this->artisan('filament-grid:install', [
        '--preferences' => 'redis',
        '--no-migrate' => true,
    ])->assertFailed();

    expect(is_file($config))->toBe($existed);
});

/**
 * @param  array<string, mixed>  $options
 * @param  (callable(string, array<string, mixed>): int)|null  $onCall
 * @return array{status: int, output: string, calls: list<array{0: string, 1: array<string, mixed>}>}
 */
function filamentGridRunInstall(string $envDirectory, array $options, ?callable $onCall = null): array
{
    $command = new class extends InstallCommand
    {
        /**
         * @var list<array{0: string, 1: array<string, mixed>}>
         */
        public array $calls = [];

        /**
         * @var (callable(string, array<string, mixed>): int)|null
         */
        public $onCall = null;

        public function call($command, array $arguments = []): int
        {
            $this->calls[] = [$command, $arguments];

            if ($this->onCall !== null) {
                return ($this->onCall)($command, $arguments);
            }

            return self::SUCCESS;
        }
    };

    $command->setLaravel(app());
    $command->onCall = $onCall;
    app()->useEnvironmentPath($envDirectory);

    $output = new BufferedOutput;
    $status = $command->run(new ArrayInput($options), $output);

    return [
        'status' => $status,
        'output' => $output->fetch(),
        'calls' => $command->calls,
    ];
}

function filamentGridTemporaryEnv(string $contents): string
{
    $directory = sys_get_temp_dir() . '/filament-grid-install-' . bin2hex(random_bytes(4));
    mkdir($directory);
    file_put_contents($directory . '/.env', $contents);

    return $directory;
}

function filamentGridRemoveEnv(string $directory): void
{
    $env = $directory . '/.env';

    if (is_file($env)) {
        unlink($env);
    }

    if (is_dir($directory)) {
        rmdir($directory);
    }
}
