<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Hides other users' private pages, and every page in their private spaces, from the user whose request is being handled.
 *
 * Like OwnedByUserScope it only applies where the ScopeToCurrentUser middleware announced a user, so the scheduler and console commands see every page.
 */
class VisiblePageScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (app()->bound(OwnedByUserScope::KEY)) {
            // whereHas applies the space's own VisibleSpaceScope.
            $builder->whereHas('space')->where(fn (Builder $query) => $query
                ->where($model->qualifyColumn('is_private'), false)
                ->orWhere($model->qualifyColumn('created_by'), app(OwnedByUserScope::KEY)));
        }
    }
}
