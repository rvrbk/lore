<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limits a model to the rows of the workspace of the user whose request is being handled.
 *
 * Like OwnedByUserScope it only applies where the ScopeToCurrentUser middleware announced a user, so the scheduler,
 * console commands and public pages see every workspace and must pick the one they mean themselves.
 */
class WorkspaceScope implements Scope
{
    /** The container key under which the middleware announces the current user's workspace id. */
    public const KEY = 'current-workspace-id';

    public function apply(Builder $builder, Model $model): void
    {
        if (app()->bound(self::KEY)) {
            $builder->where($model->qualifyColumn('workspace_id'), app(self::KEY));
        }
    }
}
