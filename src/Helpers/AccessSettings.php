<?php

namespace IlBronza\FileCabinet\Helpers;

use IlBronza\Category\Models\Category;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Models\Form;
use IlBronza\FileCabinet\Models\Formrow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class AccessSettings
{
    public static function models(): array
    {
        return [
            'filecabinet' => Filecabinet::getProjectClassName(),
            'category' => config('category.models.category.class', Category::class),
            'form' => Form::getProjectClassName(),
            'formrow' => Formrow::getProjectClassName(),
        ];
    }

    public static function canManage(Model $model): bool
    {
        if (! auth()->user()?->hasAnyRole(config('filecabinet.roles.manager', [])))
            return false;
        $owner = PopulationAccess::owner($model);
        if ($owner && ((method_exists($owner, 'userCanSee') && ! $owner->userCanSee())
            || (method_exists($owner, 'userCanUpdate') && ! $owner->userCanUpdate())
            || (Gate::getPolicyFor($owner) && ! Gate::allows('update', $owner))))
            return false;
        if ($model instanceof Filecabinet && ! $owner)
            return false;

        return ! Gate::getPolicyFor($model) || Gate::allows('update', $model);
    }

    public static function url(Model $model): ?string
    {
        if (! static::canManage($model))
            return null;
        foreach (static::models() as $type => $class)
            if ($model instanceof $class)
                return route(config('filecabinet.routePrefix') . 'access.edit', [
                    'type' => $type,
                    'key' => $model->getKey(),
                ]);

        return null;
    }
}
