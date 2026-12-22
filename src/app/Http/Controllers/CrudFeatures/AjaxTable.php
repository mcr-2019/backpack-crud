<?php

namespace Backpack\CRUD\app\Http\Controllers\CrudFeatures;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\View;

trait AjaxTable
{
    /**
     * Respond with server-side DataTables data.
     *
     * The old livecontrol/eloquent-datatable dependency is intentionally not
     * used: this implementation relies only on Laravel's query builder and
     * keeps the response format expected by DataTables 1.10.
     */
    public function search()
    {
        $this->crud->hasAccessOrFail('list');

        $columns = collect($this->crud->columns)
            ->reject(function ($column) {
                return isset($column['type']) && $column['type'] === 'select_multiple';
            })
            ->pluck('name')
            ->filter()
            ->push($this->crud->model->getKeyName())
            ->unique()
            ->values()
            ->all();

        $request = request();
        $query = clone $this->crud->query;
        $model = $this->crud->model;
        $databaseColumns = $model->getConnection()
            ->getSchemaBuilder()
            ->getColumnListing($model->getTable());
        $searchableColumns = array_values(array_intersect($columns, $databaseColumns));

        // DataTables global search. Only real model columns are accepted as
        // SQL identifiers; request-provided identifiers are never trusted.
        $search = trim((string) $request->input('search.value', ''));
        if ($search !== '') {
            $searchableColumns = array_filter($searchableColumns, function ($column) {
                return is_string($column)
                    && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column);
            });

            if ($searchableColumns) {
                $query->where(function ($nestedQuery) use ($searchableColumns, $search) {
                    foreach ($searchableColumns as $column) {
                        $nestedQuery->orWhere($column, 'like', '%'.$search.'%');
                    }
                });
            }
        }

        $recordsFiltered = (clone $query)->count();
        $recordsTotal = (clone $this->crud->query)->count();

        // Apply ordering only when the requested column is part of the CRUD
        // configuration. This also prevents SQL injection through order[].
        $order = $request->input('order.0', []);
        $orderIndex = Arr::get($order, 'column');
        $visibleColumnIndex = $orderIndex !== null
            ? (int) $orderIndex - ($this->crud->details_row ? 1 : 0)
            : -1;
        $visibleColumnNames = collect($this->crud->columns)->pluck('name')->values()->all();
        $requestedColumn = $visibleColumnNames[$visibleColumnIndex] ?? null;

        if (is_string($requestedColumn) && in_array($requestedColumn, $databaseColumns, true)) {
            $direction = strtolower((string) Arr::get($order, 'dir', 'asc')) === 'desc' ? 'desc' : 'asc';
            $query->orderBy($requestedColumn, $direction);
        }

        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', $this->crud->getDefaultPageLength());

        if ($length >= 0) {
            $query->skip($start)->take($length);
        }

        $entries = $query->get();
        $data = [];

        foreach ($entries as $entry) {
            $row = $this->crud->getRowViews($entry, $this->crud);

            if ($this->crud->buttons->where('stack', 'line')->count()) {
                $row[] = View::make('crud::inc.button_stack', ['stack' => 'line'])
                    ->with('crud', $this->crud)
                    ->with('entry', $entry)
                    ->render();
            }

            if ($this->crud->details_row) {
                array_unshift($row, View::make('crud::columns.details_row_button')
                    ->with('crud', $this->crud)
                    ->with('entry', $entry)
                    ->render());
            }

            $data[] = $row;
        }

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }
}
