<?php

namespace App\Models\Scopes;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class InstitutionScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = Tenant::currentId();

        if ($tenantId) {
            $builder->where($model->getTable().'.institution_id', $tenantId);
        }
    }
}