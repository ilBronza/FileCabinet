<?php

namespace IlBronza\FileCabinet\Helpers;

use IlBronza\AccountManager\Authorization\ModelAccess;
use IlBronza\Category\Models\Category;
use IlBronza\FileCabinet\Models\Dossier;
use IlBronza\FileCabinet\Models\Dossierrow;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Models\Form;
use IlBronza\FileCabinet\Models\Formrow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class HierarchyAccess
{
    public const ACTIONS = [
        'read',
        'write',
        'delete',
    ];

    public static function allows(Model $model, string $action, ?object $user = null): bool
    {
        if (! in_array($action, static::ACTIONS, true))
            return false;
        // With no configured restrictions, preserve the application's existing baseline.
        if (! (new \IlBronza\AccountManager\Models\ModelRoleAction)->setConnection($model->getConnectionName())->newQuery()->exists())
            return true;
        $user ??= auth()->user();
        return app(ModelAccess::class)->allowsAll(static::nodes($model), $action === 'read' ? [
            'read',
        ] : [
            'read',
            $action,
        ], $user);
    }

    /** Every applicable ancestor restricts access, including shared dossier associations. */
    public static function nodes(Model $model): Collection
    {
        $nodes = collect();
        $visit = function (?Model $node) use (&$visit, $nodes): void {
            if (! $node)
                return;
            $key = $node->getMorphClass() . ':' . $node->getKey();
            if ($nodes->has($key))
                return;
            $nodes->put($key, $node);
            if ($node instanceof Dossierrow) {
                $visit($node->getDossier());
                $visit($node->getFormrow());
            } elseif ($node instanceof Dossier) {
                $visit($node->getForm());
                if ($node->parent_id)
                    $visit($node->getParent());
                foreach ($node->getFilecabinets() as $cabinet)
                    $visit($cabinet);
            } elseif ($node instanceof Filecabinet) {
                if ($node->parent_id)
                    $visit($node->getParent());
                if ($node->category_id)
                    $visit($node->getCategory());
            } elseif ($node instanceof Formrow) {
                $visit($node->getForm());
            } elseif ($node instanceof Form) {
                if ($node->parent_id)
                    $visit($node->getParent());
                if ($node->category_id)
                    $visit($node->getCategory());
                foreach ($node->getCategories() as $category)
                    $visit($category);
            } elseif ($node instanceof Category && $node->parent_id) {
                $visit($node->getParent());
            }
        };
        $visit($model);

        return $nodes->values();
    }

    public static function authorize(Model $model, string $action): void
    {
        abort_unless(static::allows($model, $action), 403);
        if ($action !== 'delete')
            return;
        foreach ($model::$deletingRelationships ?? [] as $relation) {
            foreach ($model->{$relation}()->get() as $child) {
                if ($child instanceof Dossier || $child instanceof Dossierrow || $child instanceof Filecabinet)
                    PopulationAccess::authorize($child, 'delete');
                else
                    static::authorize($child, 'delete');
            }
        }
    }

    public static function visible(Collection $models): Collection
    {
        return $models->filter(fn ($model) => static::allows($model, 'read'));
    }
}
