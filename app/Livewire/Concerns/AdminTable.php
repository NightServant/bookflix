<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * The list behind every admin table (A4): a search (`q`), a sort and the page's filters, all in the query string, ten rows a page. A sort is
 * one of the page's own columns (`name` ascending, `-name` descending) or nothing: any other value is dropped before it can reach SQL. A
 * change to the search, the sort or a filter goes back to page 1, and a page past the end shows the last page, never an empty table.
 */
trait AdminTable
{
    use WithPagination;

    public const PER_PAGE = 10;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $sort = '';

    /**
     * The columns this table can be sorted by.
     *
     * @return list<string>
     */
    abstract protected function sortable(): array;

    /**
     * The sort when none is chosen, in the same form as `$sort`.
     */
    protected function defaultSort(): string
    {
        return '';
    }

    /**
     * The names of the page's own `#[Url]` filter properties: changing one returns to page 1.
     *
     * @return list<string>
     */
    protected function filterProperties(): array
    {
        return [];
    }

    /**
     * A column header was clicked: sort by it, or flip the direction when it is already the sort.
     */
    public function sortBy(string $column): void
    {
        if (! in_array($column, $this->sortable(), true)) {
            return;
        }

        $this->sort = $this->sort === $column ? '-'.$column : $column;

        $this->resetPage();
    }

    /**
     * A sort set from the browser that is not one of the table's columns is dropped.
     */
    public function updatedSort(): void
    {
        $this->sort = $this->allowedSort($this->sort) ? $this->sort : '';
    }

    /**
     * Back to page 1 when what is listed changes (a Livewire trait hook, so a page can still have its own `updated`).
     */
    public function updatedAdminTable(string $name, mixed $value): void
    {
        if ($name === 'search' || $name === 'sort' || in_array($name, $this->filterProperties(), true)) {
            $this->resetPage();
        }
    }

    /**
     * A sort that came in the link is checked too, before anything is drawn.
     */
    public function renderingAdminTable(): void
    {
        $this->updatedSort();
    }

    public function sortedBy(string $column): bool
    {
        return ltrim($this->effectiveSort(), '-') === $column;
    }

    public function sortDirection(): string
    {
        return str_starts_with($this->effectiveSort(), '-') ? 'desc' : 'asc';
    }

    /**
     * The query in the chosen order (or the page's default), then by the tie-breaker so a page never repeats or skips a row. A base query
     * works too (a grouped one, whose sort may name one of its own output columns).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>|QueryBuilder  $query
     * @return ($query is QueryBuilder ? QueryBuilder : Builder<TModel>)
     */
    protected function ordered(Builder|QueryBuilder $query, ?string $tieBreaker = 'id'): Builder|QueryBuilder
    {
        $sort = $this->effectiveSort();

        if ($sort !== '') {
            $query->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc');
        }

        if ($tieBreaker !== null) {
            $query->orderBy($tieBreaker);
        }

        return $query;
    }

    /**
     * Ten rows of the query; a page past the end becomes the last page.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>|QueryBuilder  $query
     * @return ($query is QueryBuilder ? LengthAwarePaginator<int, \stdClass> : LengthAwarePaginator<int, TModel>)
     */
    protected function paginated(Builder|QueryBuilder $query): LengthAwarePaginator
    {
        $rows = $query->paginate(self::PER_PAGE);

        if ($rows->isEmpty() && $rows->currentPage() > 1) {
            $this->setPage($rows->lastPage());
            $rows = $query->paginate(self::PER_PAGE);
        }

        return $rows;
    }

    /**
     * The search as an `ilike` pattern that matches it anywhere, with `%`, `_` and `\` taken literally; null when there is no search.
     */
    protected function like(): ?string
    {
        $term = trim($this->search);

        return $term === '' ? null : '%'.addcslashes($term, '%_\\').'%';
    }

    /**
     * A filter value from the query string, or the default when it is not one of the allowed values.
     *
     * @param  list<string>  $allowed
     */
    protected function choice(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function effectiveSort(): string
    {
        return $this->allowedSort($this->sort) ? $this->sort : $this->defaultSort();
    }

    private function allowedSort(string $sort): bool
    {
        return $sort !== '' && in_array(ltrim($sort, '-'), $this->sortable(), true);
    }
}
