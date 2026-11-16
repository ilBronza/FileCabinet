<?php

namespace IlBronza\FileCabinet\Http\Middleware;

use Closure;
use IlBronza\FileCabinet\Helpers\AccessSettings;
use IlBronza\FileCabinet\Helpers\HierarchyAccess;
use IlBronza\FileCabinet\Helpers\PopulationAccess;
use IlBronza\FileCabinet\Models\Dossier;
use IlBronza\FileCabinet\Models\Dossierrow;
use IlBronza\FileCabinet\Models\Filecabinet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuthorizeModelAccess
{
    public function handle(Request $request, Closure $next)
    {
        // Managers must be able to repair a rule that also denies themselves data access.
        if (str_starts_with($request->route()?->getName() ?? '', config('filecabinet.routePrefix') . 'access.'))
            return $next($request);
        $method = $request->route()?->getActionMethod();
        $action = $request->isMethod('DELETE') ? 'delete' : ($request->isMethodSafe() ? 'read' : 'write');
        if (in_array($method, [
            'createNewInstance',
            'updateFields',
            'clone',
            'condense',
            'move',
            'attachByCategory',
        ], true))
            $action = 'write';
        $models = AccessSettings::models() + [
            'dossier' => Dossier::getProjectClassName(),
            'dossierrow' => Dossierrow::getProjectClassName(),
            'targetRow' => \IlBronza\FileCabinet\Models\Formrow::getProjectClassName(),
        ];
        foreach ($models as $parameter => $class) {
            $value = $request->route()?->parameter($parameter);
            if (! $value)
                continue;
            $model = $value instanceof Model ? $value : $class::query()->find($value);
            // Some legacy routes identify forms/categories by slug.
            if (! $model && in_array($parameter, [
                'form',
                'category',
            ], true))
                $model = $class::query()->where('slug', $value)->first();
            abort_unless($model, 404);
            if ($model instanceof Filecabinet || $model instanceof Dossier || $model instanceof Dossierrow)
                PopulationAccess::authorize($model, $action);
            else
                HierarchyAccess::authorize($model, $action);
        }

        return $next($request);
    }
}
