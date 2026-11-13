<?php

namespace IlBronza\FileCabinet\Helpers;

use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Models\Form;

class PopulationLayout
{
    public const LAYOUTS = ['cards', 'table', 'table_vertical', 'dl', 'dl_horizontal'];

    public static function resolve(?Form $form = null, ?Filecabinet $filecabinet = null): string
    {
        foreach ([$form?->population_layout, $filecabinet?->population_layout, config('filecabinet.population.layout')] as $layout) {
            if (in_array($layout, self::LAYOUTS, true))
                return $layout;
        }

        return 'cards';
    }

    public static function fieldParameters(): array
    {
        $options = ['' => __('filecabinet::population.inherit')];
        foreach (self::LAYOUTS as $layout)
            $options[$layout] = __('filecabinet::population.layouts.' . $layout);

        return [
            'type' => 'select',
            'multiple' => false,
            'select2' => false,
            'mustBeSorted' => false,
            'rules' => 'nullable|string|in:' . implode(',', self::LAYOUTS),
            'possibleValuesArray' => $options,
            'tooltip' => 'filecabinet::population.layoutHelp',
        ];
    }
}
