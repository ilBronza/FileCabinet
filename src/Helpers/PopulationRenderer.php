<?php

namespace IlBronza\FileCabinet\Helpers;

use IlBronza\FileCabinet\Models\Dossier;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Models\Formrow;
use Illuminate\Support\Collection;

class PopulationRenderer
{
    public static function groups(Collection $dossiers, ?Filecabinet $filecabinet, string $viewMode): Collection
    {
        $groups = collect();
        $tables = [];
        $indexes = [];
        $dossiers = PopulationOrdering::dossiers(HierarchyAccess::visible($dossiers));

        foreach ($dossiers as $dossier) {
            $formId = $dossier->form_id;
            $indexes[$formId] = ($indexes[$formId] ?? 0) + 1;
            $dossier->setDisplaySortingIndex($indexes[$formId]);
        }

        foreach ($dossiers as $dossier) {
            // Standalone population/edit screens must always expose the actual form.
            $layout = $filecabinet && in_array($viewMode, ['populate', 'show'], true)
                ? $dossier->getForm()->getPopulationLayout($filecabinet) : 'cards';

            if ($layout === 'table') {
                if (isset($tables[$dossier->form_id]))
                    continue;
                $tables[$dossier->form_id] = true;
                $elements = $dossiers->where('form_id', $dossier->form_id)->values();
            } else {
                $elements = collect([$dossier]);
            }

            $groups->push(['layout' => $layout, 'dossiers' => $elements]);
        }

        return $groups;
    }

    public static function rows(Dossier $dossier): Collection
    {
        return $dossier->getSortedDossierrows()->filter(fn ($row) => $row->getFormrow() && HierarchyAccess::allows($row, 'read'));
    }

    public static function value(Dossier $dossier, Formrow $formrow): string
    {
        // Do not call getDossierrowByFormrow(): it creates missing rows on reads.
        return static::rows($dossier)->where('formrow_id', $formrow->getKey())
            ->map(fn ($row) => view('filecabinet::dossiers.population._value', ['dossierrow' => $row])->render())
            ->implode('<br>');
    }

    public static function columns(Collection $dossiers): Collection
    {
        // Population uses every visible field, including fields excluded from
        // summary indexes by table_show. Respect the host's row visibility rules.
        return $dossiers->flatMap(fn ($dossier) => static::rows($dossier)->map->getFormrow())
            ->unique(fn ($formrow) => $formrow->getKey())->sortBy('sorting_index')->values();
    }

    public static function controls(Collection $dossiers, string $viewMode): array
    {
        $controls = ['number'];
        $editable = $viewMode === 'populate'
            ? $dossiers->filter(fn ($dossier) => PopulationAccess::canUpdate($dossier)) : collect();

        if ($editable->isEmpty())
            return $controls;
        if ($dossiers->contains(fn ($dossier) => PopulationAccess::canDelete($dossier)))
            $controls[] = 'archive';
        if ($editable->contains(fn ($dossier) => $dossier->mustBeUpdated()))
            $controls[] = 'update';

        return array_merge($controls, ['save', 'cancel']);
    }
}
