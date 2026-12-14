<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Cursor pagination per docs/TICKETOS_API.md §10: page[limit] (max 100)
 * and page[cursor]; meta.page.next_cursor is null on the last page.
 */
final class CursorPage
{
    public const MAX_LIMIT = 100;

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return CursorPaginator<int, TModel>
     */
    public static function paginate(Builder $query, Request $request, int $default = 25): CursorPaginator
    {
        $limit = (int) $request->input('page.limit', $default);
        $limit = max(1, min($limit, self::MAX_LIMIT));
        $cursor = $request->input('page.cursor');

        return $query->cursorPaginate($limit, ['*'], 'page[cursor]', is_string($cursor) ? $cursor : null);
    }

    /**
     * @param  CursorPaginator<int, mixed>  $paginator
     * @return array<string, mixed>
     */
    public static function meta(CursorPaginator $paginator): array
    {
        return ['page' => [
            'limit' => $paginator->perPage(),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]];
    }
}
