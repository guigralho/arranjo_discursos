<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Resolve the list ordering requested through `orderField`/`orderDir` against an allow-list,
     * so the column (or SQL expression) used in ORDER BY never comes from user input.
     * Unknown fields fall back to the default ordering; unknown directions to the default direction.
     *
     * @param  array<string, string>  $sortableColumns  request key => column or SQL expression
     * @return array{0: string, 1: string} the column expression and the direction
     */
    protected function resolveSorting(Request $request, array $sortableColumns, string $defaultField, string $defaultDirection = 'asc'): array
    {
        $field = $request->input('orderField');

        if (! is_string($field) || ! array_key_exists($field, $sortableColumns)) {
            return [$sortableColumns[$defaultField], $defaultDirection];
        }

        $direction = strtolower((string) $request->input('orderDir'));

        return [$sortableColumns[$field], in_array($direction, ['asc', 'desc'], true) ? $direction : $defaultDirection];
    }
}
