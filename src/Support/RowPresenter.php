<?php

declare(strict_types=1);

namespace Coolsam\FilamentGrid\Support;

use Coolsam\FilamentGrid\Grid;
use Illuminate\Database\Eloquent\Model;

/**
 * Turns a record into the row payload the browser grid renders and edits.
 */
class RowPresenter
{
    public function __construct(protected Grid $grid) {}

    /**
     * @return array<string, mixed>
     */
    public function present(Model $record, ?string $key = null): array
    {
        $values = [];
        $labels = [];
        $cells = [];
        $readonly = [];

        $affixes = [];

        foreach ($this->grid->getColumns() as $name => $column) {
            $state = $column->getState($record);

            $values[$name] = $column->toEditorValue($state);
            $cells[$name] = $column->renderCell($record);

            $label = $column->getEditorLabel($record, $state);

            if ($label !== null) {
                $labels[$name] = $label;
            }

            $columnAffixes = $column->affixesFor($record, $state);

            if ($columnAffixes['prefix'] !== '' || $columnAffixes['suffix'] !== '') {
                $affixes[$name] = $columnAffixes;
            }

            if ($column->hasRecordDependentReadOnly() && $column->isReadOnly($record)) {
                $readonly[] = $name;
            }
        }

        $editable = $this->grid->isFieldMode()
            ? $this->grid->isEditable()
            : $this->grid->canEditRecord($record);

        return [
            'key' => $key ?? (string) $record->getKey(),
            'values' => $values,
            'labels' => (object) $labels,
            'cells' => $cells,
            'readonly' => $readonly,
            'editable' => $editable,
            'url' => $this->grid->isFieldMode() ? null : $this->grid->getRecordUrl($record),
            'actions' => $this->grid->recordActionsFor($record),
            ...($affixes === [] ? [] : ['affixes' => $affixes]),
        ];
    }

    /**
     * @param  iterable<Model>  $records
     * @return array<int, array<string, mixed>>
     */
    public function presentMany(iterable $records): array
    {
        $rows = [];

        foreach ($records as $record) {
            $rows[] = $this->present($record);
        }

        return $rows;
    }
}
