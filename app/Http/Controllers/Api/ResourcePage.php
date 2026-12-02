<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ResourcePage
{
    public static function from(Request $request, array $rows, array $sortable, array $searchable): array
    {
        $sorts = [...$sortable, ...array_map(fn ($key) => '-'.$key, $sortable)];
        $query = $request->validate([
            'page' => 'sometimes|integer|min:1|max:1000000',
            'limit' => 'sometimes|integer|between:1,100',
            'sort' => ['sometimes', 'string', Rule::in($sorts)],
            'q' => 'sometimes|nullable|string|max:200',
        ]);
        $page = (int) ($query['page'] ?? 1);
        $limit = (int) ($query['limit'] ?? 20);
        $sort = $query['sort'] ?? $sortable[0];
        $key = ltrim($sort, '-');
        $needle = trim($query['q'] ?? '');
        $items = collect($rows)->when($needle !== '', fn ($list) => $list->filter(function ($row) use ($needle, $searchable) {
            foreach ($searchable as $field) {
                if (Str::contains((string) ($row[$field] ?? ''), $needle, ignoreCase: true)) {
                    return true;
                }
            }

            return false;
        }))->sortBy([[$key, str_starts_with($sort, '-') ? 'desc' : 'asc'], ['id', 'asc']]);
        $total = $items->count();

        return ['data' => $items->forPage($page, $limit)->values()->all(), 'meta' => [
            'page' => $page, 'limit' => $limit, 'total' => $total, 'total_pages' => (int) ceil($total / $limit),
        ]];
    }
}
