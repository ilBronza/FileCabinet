<?php

namespace IlBronza\FileCabinet\Helpers;

use Illuminate\Support\Collection;

/** Read the live Form order rather than the copy stored when a dossier was created. */
class PopulationOrdering
{
    public static function dossiers(Collection $dossiers): Collection
    {
        return $dossiers->sortBy([
            fn ($a, $b) => ($a->getForm()->sorting_index ?? $a->sorting_index ?? PHP_INT_MAX)
                <=> ($b->getForm()->sorting_index ?? $b->sorting_index ?? PHP_INT_MAX),
            fn ($a, $b) => strnatcmp((string) $a->form_id, (string) $b->form_id),
            fn ($a, $b) => strcmp((string) $a->created_at, (string) $b->created_at),
            fn ($a, $b) => strnatcmp((string) $a->getKey(), (string) $b->getKey()),
        ])->values();
    }
}
