<?php
namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    protected function selectedIds(Request $request): array
    {
        return $request->validate([
            'ids' => 'required|array|list',
            'ids.*' => 'required|integer|min:1|distinct',
        ])['ids'];
    }

    protected function listing($query, array $columns, string $page = 'page')
    {
        $key = $page === 'page' ? 'q' : $page.'_q';
        $term = request()->query($key);
        if (is_string($term) && trim($term) !== '') {
            $pattern = '%'.trim($term).'%';
            // Group search alternatives within the existing ownership and trash filters.
            $query->where(function ($search) use ($columns, $pattern) {
                foreach ($columns as $column) {
                    if (str_contains($column, '.')) {
                        [$relation, $field] = explode('.', $column, 2);
                        $search->orWhereHas($relation, fn ($related) => $related->where($field, 'like', $pattern));
                    } else {
                        $search->orWhere($column, 'like', $pattern);
                    }
                }
            });
        }

        return $query->orderByDesc('id')->paginate(25, ['*'], $page)->withQueryString();
    }
}
