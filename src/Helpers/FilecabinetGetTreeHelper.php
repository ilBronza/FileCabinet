<?php

namespace IlBronza\FileCabinet\Helpers;

use IlBronza\FileCabinet\Models\Filecabinet;

class FilecabinetGetTreeHelper
{
	static function getDescendantTreeWithForms(Filecabinet $filecabinet)
	{
		$tree = Filecabinet::getProjectClassName()::getFullTreeWithRelatedElements($filecabinet->getKey(), ['dossiers']);
        static::filterTree($tree);

        return $tree;
	}
    protected static function filterTree(Filecabinet $cabinet): void
    {
        $children = HierarchyAccess::visible($cabinet->getRecursiveChildren());
        $cabinet->setRelation('recursiveChildren', $children);
        $cabinet->setRelation('children', $children);
        foreach ($children as $child)
            static::filterTree($child);
    }
}
