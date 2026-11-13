<?php

namespace IlBronza\FileCabinet\Helpers;

use IlBronza\Category\Helpers\HierarchicalCategoryExtractorHelper;
use IlBronza\FileCabinet\Models\Filecabinet;
use Illuminate\Support\Facades\DB;

/** Synchronize the category tree and associations; never delete dossiers or answers. */
class FilecabinetTemplateSyncHelper
{
    public static function sync(Filecabinet $filecabinet): bool
    {
        $root = $filecabinet->isRoot() ? $filecabinet : $filecabinet->getRoot();
        $template = $root->getFilecabinetTemplate();
        $owner = $root->getFilecabinetable();
        if (! $template || ! $owner || ! $template->getCategory())
            return false;

        return $root->getConnection()->transaction(function () use ($root, $template, $owner) {
            $root->newQuery()->whereKey($root->getKey())->lockForUpdate()->firstOrFail();
            $tree = HierarchicalCategoryExtractorHelper::extractRecursiveCategorizables($template->getCategory(), ['forms', 'directForms']);
            $root->load('recursiveChildren');
            $flatten = function ($cabinet) use (&$flatten) {
                return collect([$cabinet])->merge($cabinet->recursiveChildren->flatMap($flatten));
            };
            $existing = $flatten($root)->keyBy('category_id');
            $visited = [];
            $changed = static::syncNode($tree, $root, $owner, $template, $existing, $visited);
            // Structural nodes removed from the template disappear without model delete cascades.
            foreach ($existing as $cabinet) {
                if (! in_array($cabinet->getKey(), $visited, true) && ! $cabinet->isRoot()) {
                    $cabinet->newQuery()->whereKey($cabinet->getKey())->update(['deleted_at' => now()]);
                    $changed = true;
                }
            }
            return $changed;
        });
    }

    private static function syncNode($node, Filecabinet $cabinet, $owner, $template, $existing, array &$visited): bool
    {
        $changed = false;
        $attributes = ['filecabinet_template_id' => $template->getKey(), 'sorting_index' => $node->getCategory()->sorting_index];
        foreach ($attributes as $key => $value)
            $cabinet->{$key} = $value;
        if ($cabinet->isDirty()) {
            $cabinet->save();
            $changed = true;
        }

        $visited[] = $cabinet->getKey();
        $dossiers = collect();
        foreach ($node->getFormElements()->unique('id') as $form) {
            $instances = DossierCreatorHelper::ownerDossiers($owner)->where('form_id', $form->getKey())->get();
            if ($instances->isEmpty() && $form->canAutomaticallyBeCreatedBy($owner))
                $instances->push(DossierCreatorHelper::createByForm($owner, $form));
            $dossiers = $dossiers->merge($instances);
        }
        $changed = (bool) AttachExistingDossiersHelper::attach($cabinet, $dossiers) || $changed;
        $obsolete = DB::connection($cabinet->getConnectionName())->table($cabinet->dossiers()->getTable())
            ->where('filecabinet_id', $cabinet->getKey())->whereNull('deleted_at');
        if ($dossiers->isNotEmpty())
            $obsolete->whereNotIn('dossier_id', $dossiers->pluck('id')->all());
        $changed = (bool) $obsolete->update(['deleted_at' => now(), 'updated_at' => now()]) || $changed;

        foreach ($node->getChildrenCategories()->sortBy('category.sorting_index') as $childNode) {
            $child = $existing->get($childNode->getCategory()->getKey());
            if (! $child) {
                $class = Filecabinet::getProjectClassName();
                $child = new $class;
                $child->category()->associate($childNode->getCategory());
                $child->filecabinetable()->associate($owner);
            }
            $child->parent_id = $cabinet->getKey();
            $changed = static::syncNode($childNode, $child, $owner, $template, $existing, $visited) || $changed;
        }
        return $changed;
    }
}
