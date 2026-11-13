<?php

namespace IlBronza\FileCabinet\Providers\FieldsetsParameters;

use IlBronza\FileCabinet\Helpers\PopulationLayout;
use IlBronza\Form\Helpers\FieldsetsProvider\FieldsetParametersFile;

class FilecabinetEditUpdateFieldsetsParameters extends FieldsetParametersFile
{
    public function _getFieldsetsParameters(): array
    {
        return [
            'populationSettings' => [
                'translationPrefix' => 'filecabinet::fields',
                'fields' => [
                    'population_layout' => PopulationLayout::fieldParameters(),
                    'collapsible_menu' => [
                        'type' => 'filecabinet::providers.formFields.filecabinetMenu',
                        'multiple' => false,
                        'mustBeSorted' => false,
                        'list' => [
                            '' => __('filecabinet::fields.menu_use_configuration'),
                            0 => __('filecabinet::fields.menu_fixed'),
                            1 => __('filecabinet::fields.menu_collapsible'),
                        ],
                        'rules' => 'present|nullable|boolean',
                    ],
                ],
                'width' => ['large@m'],
            ],
        ];
    }
}
