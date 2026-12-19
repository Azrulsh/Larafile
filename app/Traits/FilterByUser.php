<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

trait FilterByUser
{
    protected static function bootFilterByUser(): void
    {
        // Models can stay booted across requests. Resolve the user when the query runs.
        static::addGlobalScope('created_by_id', function (Builder $query): void {
            if (app()->runningInConsole() && !request()->route()) {
                return;
            }

            $user = Auth::user();
            if (!$user || ($user->isAdministrator() && session(static::filterKey(), 'all') !== 'my')) {
                return;
            }

            $query->where($query->qualifyColumn('created_by_id'), $user->id);
        });

        static::creating(function ($model): void {
            if (!app()->runningInConsole() || request()->route()) {
                $model->created_by_id = Auth::id();
            }
        });
    }

    public static function filteredQuery(Request $request): Builder
    {
        $filter = $request->query('filter');
        if ($request->user()->isAdministrator() && in_array($filter, ['my', 'all'], true)) {
            $request->session()->put(static::filterKey(), $filter);
        }

        return static::query();
    }

    private static function filterKey(): string
    {
        return class_basename(static::class).'.filter';
    }
}
