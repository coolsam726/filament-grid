<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Filters;

use Closure;
use Coolsam\FilamentGrid\Concerns\CanTranslateLabel;
use Filament\Support\Concerns\EvaluatesClosures;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * A predefined search-panel filter. Filters in the same group are combined
 * with OR, filters in different groups with AND (Odoo semantics).
 */
class Filter
{
    use CanTranslateLabel;
    use EvaluatesClosures;

    protected string | Closure | null $label = null;

    protected ?string $group = null;

    protected ?Closure $query = null;

    protected bool $isDefault = false;

    final public function __construct(protected string $name) {}

    public static function make(string $name): static
    {
        return app(static::class, ['name' => $name]);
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

    public function getLabel(): string
    {
        return $this->translateLabelIfNeeded((string) ($this->evaluate($this->label) ?? Str::headline($this->name)));
    }

    public function group(?string $group): static
    {
        $this->group = $group;

        return $this;
    }

    public function getGroup(): string
    {
        return $this->group ?? $this->name;
    }

    /**
     * @param  Closure(Builder $query): mixed  $callback
     */
    public function query(Closure $callback): static
    {
        $this->query = $callback;

        return $this;
    }

    public function default(bool $condition = true): static
    {
        $this->isDefault = $condition;

        return $this;
    }

    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    public function apply(Builder $query): void
    {
        if ($this->query) {
            $this->evaluate($this->query, ['query' => $query], [Builder::class => $query]);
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
            'group' => $this->getGroup(),
            'default' => $this->isDefault(),
        ];
    }
}
