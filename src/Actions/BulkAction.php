<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Actions;

use Closure;
use Coolsam\FilamentGrid\Concerns\CanTranslateLabel;
use Coolsam\FilamentGrid\Grid;
use Filament\Notifications\Notification;
use Filament\Support\Concerns\EvaluatesClosures;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * An entry in the grid's "Actions" menu, run against the selected records.
 */
class BulkAction
{
    use CanTranslateLabel;
    use EvaluatesClosures;

    protected string | Closure | null $label = null;

    protected ?string $color = null;

    protected bool $requiresConfirmation = false;

    protected string | Closure | null $confirmationHeading = null;

    protected string | Closure | null $confirmationDescription = null;

    protected ?Closure $action = null;

    protected ?Closure $authorize = null;

    protected string | Closure | null $successNotificationTitle = null;

    protected ?Grid $grid = null;

    final public function __construct(protected string $name) {}

    public static function make(string $name): static
    {
        return app(static::class, ['name' => $name]);
    }

    /**
     * Deletes the selected records the user is allowed to delete.
     */
    public static function delete(): static
    {
        return static::make('delete')
            ->label(__('filament-grid::grid.actions.delete'))
            ->color('danger')
            ->requiresConfirmation()
            ->confirmationDescription(fn (Collection $records): string => trans_choice('filament-grid::grid.actions.delete_confirm', $records->count(), ['count' => $records->count()]))
            ->action(function (Collection $records, Grid $grid): void {
                $deleted = 0;

                foreach ($records as $record) {
                    if ($grid->canDeleteRecord($record)) {
                        $record->delete();
                        $deleted++;
                    }
                }

                Notification::make()
                    ->success()
                    ->title(trans_choice('filament-grid::grid.actions.deleted', $deleted, ['count' => $deleted]))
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
     * Shown in the confirmation dialog. A closure receives the selected `$records`.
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
     * The closure receives the selected `$records` (and `$grid`, `$livewire`) by parameter name.
     */
    public function action(Closure $callback): static
    {
        $this->action = $callback;

        return $this;
    }

    /**
     * @param  Closure(): bool  $callback
     */
    public function authorize(Closure $callback): static
    {
        $this->authorize = $callback;

        return $this;
    }

    public function isAuthorized(): bool
    {
        return $this->authorize ? (bool) $this->evaluate($this->authorize) : true;
    }

    public function getLabel(): string
    {
        return $this->translateLabelIfNeeded((string) ($this->evaluate($this->label) ?? Str::headline($this->name)));
    }

    /**
     * @param  Collection<int, Model>  $records
     */
    public function getConfirmationDescription(Collection $records): ?string
    {
        return $this->evaluate($this->confirmationDescription, ['records' => $records], [Collection::class => $records]);
    }

    /**
     * @param  Collection<int, Model>  $records
     */
    public function run(Collection $records): void
    {
        if (! $this->action) {
            return;
        }

        $this->evaluate($this->action, ['records' => $records], [Collection::class => $records]);

        if ($title = $this->evaluate($this->successNotificationTitle)) {
            Notification::make()->success()->title($title)->send();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toClientConfig(): array
    {
        return [
            'name' => $this->getName(),
            'label' => $this->getLabel(),
            'color' => $this->color,
            'confirm' => $this->requiresConfirmation ? [
                'heading' => $this->evaluate($this->confirmationHeading) ?? $this->getLabel(),
                'hasDescription' => $this->confirmationDescription !== null,
            ] : null,
        ];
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
