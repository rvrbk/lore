<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Hides other users' private spaces. Like VisiblePageScope it only applies while a signed-in request is handled. */
class VisibleSpaceScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (app()->bound(OwnedByUserScope::KEY)) {
            $builder->where(fn (Builder $query) => $query
                ->where($model->qualifyColumn('is_private'), false)
                ->orWhere($model->qualifyColumn('created_by'), app(OwnedByUserScope::KEY)));
        }
    }
}
