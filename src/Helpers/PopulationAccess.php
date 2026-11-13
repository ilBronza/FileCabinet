<?php

namespace IlBronza\FileCabinet\Helpers;

use IlBronza\FileCabinet\Models\Dossier;
use IlBronza\FileCabinet\Models\Dossierrow;
use IlBronza\FileCabinet\Models\Filecabinet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class PopulationAccess
{
    public static function owner(Model $model): ?Model
    {
        return match (true) {
            $model instanceof Filecabinet => $model->getFilecabinetable(),
            $model instanceof Dossier => $model->getDossierable(),
            $model instanceof Dossierrow => $model->getDossierable(),
            default => null,
        };
    }

    public static function canUpdate(Model $model): bool
    {
        $owner = static::owner($model);
        return $owner && (! method_exists($owner, 'userCanUpdate') || $owner->userCanUpdate())
            && (! Gate::getPolicyFor($owner) || Gate::allows('update', $owner));
    }

    public static function authorize(Model $model, bool $write = false): void
    {
        $owner = static::owner($model);
        abort_unless($owner, 404);
        abort_if(method_exists($owner, 'userCanSee') && ! $owner->userCanSee(), 403);
        if ($write) {
            abort_unless(static::canUpdate($model), 403);
            if ($model instanceof Dossierrow)
                abort_if($model->isFormfieldReadOnly(), 403);
        }
    }
}
