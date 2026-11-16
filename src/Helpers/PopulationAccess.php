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

    public static function canRead(Model $model): bool
    {
        $owner = static::owner($model);

        return static::ownerCanRead($owner) && HierarchyAccess::allows($model, 'read');
    }

    protected static function ownerCanRead(?Model $owner): bool
    {
        return $owner && (! method_exists($owner, 'userCanSee') || $owner->userCanSee())
            && (! Gate::getPolicyFor($owner) || Gate::allows('view', $owner));
    }

    public static function canUpdate(Model $model): bool
    {
        $owner = static::owner($model);

        return static::ownerCanRead($owner)
            && (! method_exists($owner, 'userCanUpdate') || $owner->userCanUpdate())
            && (! Gate::getPolicyFor($owner) || Gate::allows('update', $owner))
            && (! $model instanceof Dossierrow || ! $model->isFormfieldReadOnly())
            && HierarchyAccess::allows($model, 'write');
    }

    public static function canDelete(Model $model): bool
    {
        $owner = static::owner($model);

        return static::ownerCanRead($owner)
            && (! method_exists($owner, 'userCanDelete') || $owner->userCanDelete())
            && (! Gate::getPolicyFor($owner) || Gate::allows('delete', $owner))
            && HierarchyAccess::allows($model, 'delete');
    }

    public static function authorizeInput(Dossier $dossier, \Illuminate\Http\Request $request): void
    {
        static::authorize($dossier, 'write');
        foreach ([
            'field',
            'fieldname',
        ] as $pointer) {
            if (! $request->exists($pointer))
                continue;
            $id = $request->input($pointer);
            abort_unless(is_string($id), 422);
            $row = $dossier->getDossierrows()->first(fn ($row) => (string) $row->getKey() === $id);
            abort_unless($row, 404);
            static::authorize($row, 'write');
        }
        foreach ($dossier->getDossierrows() as $row)
            if ($request->exists($row->getFormfieldName()))
                static::authorize($row, 'write');
    }

    public static function authorize(Model $model, bool|string $action = false): void
    {
        abort_unless(static::owner($model), 404);
        $action = is_bool($action) ? ($action ? 'write' : 'read') : $action;
        $allowed = match ($action) {
            'read' => static::canRead($model),
            'write' => static::canUpdate($model),
            'delete' => static::canDelete($model),
            default => false,
        };
        abort_unless($allowed, 403);
        if ($action === 'delete') {
            // A parent deletion must not bypass protected answers or nested instances.
            $children = match (true) {
                $model instanceof Filecabinet => $model->getChildren()->merge($model->getDossiers()),
                $model instanceof Dossier => $model->getChildren()->merge($model->getDossierrows()),
                default => collect(),
            };
            foreach ($children as $child)
                static::authorize($child, 'delete');
        }
    }
}
