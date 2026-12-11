<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait Searchable
{
    /**
     * Case-insensitive "contains" search over the given columns, used for the
     * `?search=` query parameter. Blank terms leave the query unchanged.
     *
     * @param  Builder<static>  $query
     * @param  list<string>  $columns
     */
    public function scopeSearch(Builder $query, ?string $term, array $columns): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        // "!" is the LIKE escape character: it behaves the same on SQLite and
        // MySQL, unlike a backslash.
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        $query->where(function (Builder $query) use ($columns, $pattern) {
            foreach ($columns as $column) {
                $query->orWhereRaw('LOWER('.$query->getGrammar()->wrap($column).") LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }
}
