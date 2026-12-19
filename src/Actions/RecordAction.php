<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Actions;

use Closure;
use Coolsam\FilamentGrid\Concerns\CanTranslateLabel;
use Coolsam\FilamentGrid\Grid;
use Filament\Notifications\Notification;
use Filament\Support\Concerns\EvaluatesClosures;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * An action for one grid record: a link to another page, or a server call.
 */
class RecordAction
{
    use CanTranslateLabel;
    use EvaluatesClosures;

    protected string | Closure | null $label = null;

    protected ?string $icon = null;

    protected ?string $color = null;

    protected bool $requiresConfirmation = false;

    protected string | Closure | null $confirmationHeading = null;

    protected string | Closure | null $confirmationDescription = null;

    protected ?Closure $action = null;

    protected ?Closure $url = null;

    protected Closure | bool | null $authorize = null;

    protected ?Closure $visible = null;

    protected string | Closure | null $successNotificationTitle = null;

    protected ?Grid $grid = null;

    final public function __construct(protected string $name) {}

    public static function make(string $name): static
    {
        return app(static::class, ['name' => $name]);
    }

    /**
     * Deletes this record when {@see Grid::canDeleteRecord()} allows it.
     */
    public static function delete(): static
    {
        return static::make('delete')
            ->label(__('filament-grid::grid.actions.delete'))
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->confirmationDescription(fn (): string => trans_choice('filament-grid::grid.actions.delete_confirm', 1, ['count' => 1]))
            ->authorize(fn (Model $record, Grid $grid): bool => $grid->canDeleteRecord($record))
            ->action(function (Model $record, Grid $grid): void {
                if (! $grid->canDeleteRecord($record)) {
                    return;
                }

                $record->delete();

                Notification::make()
                    ->success()
                    ->title(trans_choice('filament-grid::grid.actions.deleted', 1, ['count' => 1]))
                    ->send();
            });
    }

    public function grid(Grid $grid): static
    {
        $this->grid = $grid;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function label(string | Closure | null $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Heroicon name (`heroicon-o-eye`, `heroicon-o-pencil-square`, `heroicon-o-trash`).
     * View, edit and delete are drawn as inline icons; any other name is kept for the client.
     */
    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    public function color(?string $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function requiresConfirmation(bool $condition = true): static
    {
        $this->requiresConfirmation = $condition;

        return $this;
    }

    public function confirmationHeading(string | Closure | null $heading): static
    {
        $this->confirmationHeading = $heading;

        return $this;
    }

    /**
     * Shown in the confirmation dialog. A closure receives the `$record`.
     */
    public function confirmationDescription(string | Closure | null $description): static
    {
        $this->confirmationDescription = $description;

        return $this;
    }

    public function successNotificationTitle(string | Closure | null $title): static
    {
        $this->successNotificationTitle = $title;

        return $this;
    }

    /**
     * Where this record's action navigates. No server round trip.
     *
     * @param  Closure(Model $record): (string | null)  $callback
     */
    public function url(Closure $callback): static
    {
        $this->url = $callback;

        return $this;
    }

    /**
     * The closure receives the `$record` (and `$grid`, `$livewire`) by parameter name.
     */
    public function action(Closure $callback): static
    {
        $this->action = $callback;

        return $this;
    }

    public function hasServerAction(): bool
    {
        return $this->action !== null;
    }

    /**
     * A boolean, or a closure that receives `$record`, `$grid` and `$livewire` by name.
     */
    public function authorize(Closure | bool $callback): static
    {
        $this->authorize = $callback;

        return $this;
    }

    /**
     * Receives `$record`, `$grid` and `$livewire` by name.
     */
    public function visible(Closure $callback): static
    {
        $this->visible = $callback;

        return $this;
    }

    public function isAuthorized(?Model $record = null): bool
    {
        if ($this->authorize === null) {
            return true;
        }

        if (is_bool($this->authorize)) {
            return $this->authorize;
        }

        if (! $record) {
            return false;
        }

        return (bool) $this->evaluate($this->authorize, $this->recordContext($record), $this->recordTypes($record));
    }

    public function isVisible(?Model $record = null): bool
    {
        if (! $this->visible) {
            return true;
        }

        if (! $record) {
            return false;
        }

        return (bool) $this->evaluate($this->visible, $this->recordContext($record), $this->recordTypes($record));
    }

    public function getLabel(): string
    {
        return $this->translateLabelIfNeeded((string) ($this->evaluate($this->label) ?? Str::headline($this->name)));
    }

    public function getUrl(?Model $record): ?string
    {
        if (! $this->url || ! $record) {
            return null;
        }

        $url = $this->evaluate($this->url, $this->recordContext($record), $this->recordTypes($record));

        return filled($url) ? (string) $url : null;
    }

    public function getConfirmationDescription(?Model $record = null): ?string
    {
        if ($this->confirmationDescription === null) {
            return null;
        }

        $description = $record
            ? $this->evaluate($this->confirmationDescription, $this->recordContext($record), $this->recordTypes($record))
            : $this->evaluate($this->confirmationDescription);

        return $description === null ? null : (string) $description;
    }

    public function run(Model $record): void
    {
        if (! $this->action) {
            return;
        }

        $this->evaluate($this->action, $this->recordContext($record), $this->recordTypes($record));

        $title = $this->evaluate($this->successNotificationTitle, $this->recordContext($record), $this->recordTypes($record));

        if ($title) {
            Notification::make()->success()->title($title)->send();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toClientConfig(Model $record): array
    {
        $config = [
            'name' => $this->getName(),
            'label' => $this->getLabel(),
            'icon' => $this->icon,
            'color' => $this->color,
            'confirm' => $this->requiresConfirmation ? [
                'heading' => (string) ($this->evaluate($this->confirmationHeading, $this->recordContext($record), $this->recordTypes($record)) ?? $this->getLabel()),
                'description' => $this->getConfirmationDescription($record),
            ] : null,
        ];

        if ($url = $this->getUrl($record)) {
            $config['url'] = $url;
        }

        return $config;
    }

    /**
     * @return array<string, Model>
     */
    protected function recordContext(Model $record): array
    {
        return ['record' => $record];
    }

    /**
     * @return array<class-string, Model>
     */
    protected function recordTypes(Model $record): array
    {
        return [Model::class => $record, $record::class => $record];
    }

    protected function resolveDefaultClosureDependencyForEvaluationByName(string $parameterName): array
    {
        return match ($parameterName) {
            'grid' => [$this->grid],
            'livewire' => [$this->grid?->getLivewire()],
            'action' => [$this],
            default => [],
        };
    }
}
