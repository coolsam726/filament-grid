<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Columns;

use Closure;
use Illuminate\Database\Eloquent\Model;

class TextColumn extends Column
{
    protected int | Closure | null $maxLength = null;

    protected bool $isEmail = false;

    /**
     * Pattern mask. `9` is a digit, `a` is a letter, `*` is any character.
     * Every other character is a literal inserted as the user types (Alpine mask syntax).
     */
    protected string | Closure | null $mask = null;

    public function getType(): string
    {
        return 'text';
    }

    public function getEditor(): ?string
    {
        return 'text';
    }

    public function maxLength(int | Closure | null $length): static
    {
        $this->maxLength = $length;

        return $this;
    }

    public function email(bool $condition = true): static
    {
        $this->isEmail = $condition;

        return $this;
    }

    /**
     * Mask the text editor while typing.
     *
     * `9` digit, `a` letter, `*` any character. Any other character is a literal.
     */
    public function mask(string | Closure | null $mask): static
    {
        $this->mask = $mask;

        return $this;
    }

    protected function getTypeRules(): array
    {
        $rules = ['string'];

        if ($maxLength = $this->evaluate($this->maxLength)) {
            $rules[] = 'max:' . $maxLength;
        }

        if ($this->isEmail) {
            $rules[] = 'email';
        }

        return $rules;
    }

    protected function renderState(mixed $state, Model $record): string
    {
        return blank($state) ? '' : e((string) $state);
    }

    protected function getExtraClientConfig(): array
    {
        $config = [
            'maxLength' => $this->evaluate($this->maxLength),
            'inputType' => $this->isEmail ? 'email' : 'text',
        ];

        $mask = $this->evaluate($this->mask);

        if (is_string($mask) && $mask !== '') {
            $config['mask'] = $mask;
        }

        return $config;
    }
}
