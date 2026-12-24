<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Staff marked "only their branch" see the records of that branch, and those that
 * belong to no branch. Everyone else, and work done without a user, is not limited.
 */
class BranchScope implements Scope
{
    /** @param  string  $path  The record's own branch column, or the relation that leads to a record which has one. */
    public function __construct(private string $path = 'branch_id') {}

    public function apply(Builder $builder, Model $model): void
    {
        $branch = self::branchId();

        if (! $branch) {
            return;
        }

        if (! str_ends_with($this->path, 'id')) {
            $builder->whereHas($this->path);

            return;
        }

        $column = $model->getTable().'.'.$this->path;
        $builder->where(fn (Builder $query) => $query->where($column, $branch)
            ->when($this->path !== 'id', fn (Builder $query) => $query->orWhereNull($column)));
    }

    /** The branch the signed-in user is limited to, if any. */
    public static function branchId(): ?int
    {
        $user = Auth::user();

        return $user?->branch_only && $user->branch_id && ! $user->isAdministrator() ? (int) $user->branch_id : null;
    }
}
