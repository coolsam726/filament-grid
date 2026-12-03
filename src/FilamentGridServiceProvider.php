<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid;

use Coolsam\FilamentGrid\Commands\InstallCommand;
use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Assets\Asset;
use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class FilamentGridServiceProvider extends PackageServiceProvider
{
    public static string $name = 'filament-grid';

    public static string $viewNamespace = 'filament-grid';

    public const ASSET_PACKAGE = 'coolsam/filament-grid';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile()
            ->hasViews(static::$viewNamespace)
            ->hasTranslations()
            ->hasMigration('create_filament_grid_preferences_table')
            ->hasCommand(InstallCommand::class);
    }

    public function packageBooted(): void
    {
        FilamentAsset::register($this->getAssets(), static::ASSET_PACKAGE);
    }

    /**
     * @return array<Asset>
     */
    protected function getAssets(): array
    {
        return [
            AlpineComponent::make('filament-grid', __DIR__ . '/../resources/dist/filament-grid.js'),
            Css::make('filament-grid', __DIR__ . '/../resources/dist/filament-grid.css')->loadedOnRequest(),
        ];
    }
}
