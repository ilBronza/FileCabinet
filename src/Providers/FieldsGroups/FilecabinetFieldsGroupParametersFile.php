<?php

namespace IlBronza\FileCabinet\Providers\FieldsGroups;

use IlBronza\Datatables\Providers\FieldsGroupParametersFile;

class FilecabinetFieldsGroupParametersFile extends FieldsGroupParametersFile
{
	static function getFieldsGroup() : array
	{
		return [
            'translationPrefix' => 'filecabinet::fields',
            'fields' => 
            [
                'mySelfPrimary' => 'primary',
                'mySelfEdit' => 'links.edit',
                'mySelfSee' => 'links.see',
                'mySelfAccess' => [
                    'type' => 'links.link',
                    'faIcon' => 'user-lock',
                    'function' => 'getAccessEditUrl',
                ],

                'name' => 'flat',
                'mySelfValue' => '_fn_getShowValue',

                'mySelfDelete' => 'links.delete'
            ]
        ];
	}
}