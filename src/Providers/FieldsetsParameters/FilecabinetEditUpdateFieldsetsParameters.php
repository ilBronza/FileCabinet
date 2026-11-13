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
                ],
                'width' => ['large@m'],
            ],
        ];
    }
}
