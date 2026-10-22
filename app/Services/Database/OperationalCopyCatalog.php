<?php

declare(strict_types=1);

namespace App\Services\Database;

use Illuminate\Validation\ValidationException;
use LogicException;

final class OperationalCopyCatalog
{
    private array $definitions;

    public function __construct(?array $definitions = null)
    {
        $this->definitions = $definitions ?? config('operational-copy.tables', []);
        foreach ($this->definitions as $table => $definition) {
            if (! is_string($table) || ! preg_match('/^[a-z][a-z0-9_]*$/', $table)
                || ! is_array($definition) || ! is_string($definition['label'] ?? null)
                || ! is_array($definition['requires'] ?? null) || ! is_array($definition['with'] ?? [])) {
                throw new LogicException('Invalid operational copy table definition.');
            }
            foreach ([...$definition['requires'], ...($definition['with'] ?? [])] as $dependency) {
                if (! is_string($dependency) || ! array_key_exists($dependency, $this->definitions)) {
                    throw new LogicException("Unknown operational copy dependency for {$table}.");
                }
            }
        }
        // Validate the entire catalogue, including currently unselected modules.
        $this->ordered($this->tables());
    }

    public function tables(): array
    {
        return array_keys($this->definitions);
    }

    public function options(): array
    {
        return array_map(fn (array $definition): string => __($definition['label']), $this->definitions);
    }

    public function dependencies(string $table): array
    {
        return $this->definitions[$table]['requires'];
    }

    public function relatedTables(string $table): array
    {
        return array_values(array_unique([...$this->dependencies($table), ...($this->definitions[$table]['with'] ?? [])]));
    }

    public function resolve(string $mode, array $selected): array
    {
        if (! in_array($mode, ['empty', 'default', 'include', 'exclude'], true)
            || count(array_filter($selected, 'is_string')) !== count($selected)
            || array_diff($selected, $this->tables()) !== [] || ($mode === 'include' && $selected === [])) {
            throw ValidationException::withMessages(['copy_tables' => __('Select supported tables to copy or exclude.')]);
        }
        if (in_array($mode, ['empty', 'default'], true)) {
            return [];
        }

        $tables = $mode === 'exclude' ? array_values(array_diff($this->tables(), $selected)) : array_values(array_unique($selected));
        // Companions describe whole aggregates, while requires determines insert
        // order. A header can include its lines without a circular ordering rule.
        $expanded = [];
        while ($tables !== []) {
            $table = array_shift($tables);
            if (isset($expanded[$table])) {
                continue;
            }
            $expanded[$table] = true;
            array_push($tables, ...$this->relatedTables($table));
        }
        $ordered = $this->ordered(array_keys($expanded));
        if ($mode === 'exclude' && ($conflicts = array_intersect($ordered, $selected)) !== []) {
            throw ValidationException::withMessages(['copy_tables' => __('Excluded tables are required by retained tables: :tables. Exclude the dependent tables too, or keep these prerequisites.', ['tables' => implode(', ', $conflicts)])]);
        }

        return $ordered;
    }

    private function ordered(array $tables): array
    {
        $result = $visiting = [];
        $visit = function (string $table) use (&$visit, &$result, &$visiting): void {
            if (isset($result[$table])) {
                return;
            }
            if (isset($visiting[$table])) {
                throw new LogicException("Cyclic operational copy dependency at {$table}.");
            }
            $visiting[$table] = true;
            foreach ($this->dependencies($table) as $dependency) {
                $visit($dependency);
            }
            unset($visiting[$table]);
            $result[$table] = true;
        };
        foreach ($tables as $table) {
            $visit($table);
        }

        return array_keys($result);
    }
}
