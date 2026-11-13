<?php

namespace IlBronza\FileCabinet\Providers\FieldsetsParameters;

use IlBronza\FileCabinet\Providers\FieldsetsParameters\Traits\PdfSettingsVisibilityTrait;
use IlBronza\Form\Helpers\FieldsetsProvider\FieldsetParametersFile;

class FormEditUpdateFieldsetsParameters extends FieldsetParametersFile
{
	use PdfSettingsVisibilityTrait;

	public function _getFieldsetsParameters() : array
	{
		return $this->configurePdfSettingsVisibility([
			'package' => [
				'translationPrefix' => 'filecabinet::fields',
				'fields' => [
					'name' => ['text' => 'string|required|max:255'],
					'slug' => ['text' => 'string|nullable|max:255'],
					'category' => [
						'type' => 'select',
						'label' => __('filecabinet::fields.mainCategory'),
						'multiple' => false,
						'mustBeSorted' => false,
						'rules' => 'nullable|exists:' . config('category.models.category.table') . ',id',
						'relation' => 'category'
					],
					'parent_id' => [
						'type' => 'select',
						'label' => 'parentForm',
						'multiple' => false,
						'rules' => 'nullable|exists:' . config('filecabinet.models.form.table') . ',id',
						'relation' => 'parent'
					],
					'categories' => [
						'type' => 'select',
						'multiple' => true,
						'mustBeSorted' => false,
						'rules' => 'nullable|exists:' . config('category.models.category.table') . ',id',
						'relation' => 'categories'
					],
					'sorting_index' => ['number' => 'integer|nullable|min:0|max:65535'],
                    'population_layout' => \IlBronza\FileCabinet\Helpers\PopulationLayout::fieldParameters(),
					'repeatable' => [
						'type' => 'boolean',
						'tooltip' => 'filecabinet::fields.repeatableTooltip',
						'rules' => 'boolean|required'
					],
					'automatically_creatable' => ['boolean' => 'bool|required'],
					'automatic_creation_checker_method' => ['text' => 'string|nullable|max:255'],
					'description' => ['texteditor' => 'string|nullable|max:2048'],
				],
				'width' => ['1-3@m']
			],
			'pdfSettings' => [
				'translationPrefix' => 'filecabinet::fields',
				'fields' => [
					'pdf_show' => [
						'type' => 'boolean',
						'rules' => 'bool|nullable',
						'tooltip' => 'filecabinet::pdfOrdering.visibilityHelp',
					],
					'pdf_sorting_index' => ['number' => 'integer|nullable|min:0|max:65535'],
					'pdf_title' => ['textarea' => 'string|nullable|max:255'],
					'pdf_description' => [
						'vertical' => true,
						'type' => 'texteditor',
						'max' => '2048',
						'rules' => 'string|nullable',
						'tooltip' => true,
					],
					'pdf_show_menu' => ['boolean' => 'bool|nullable'],
					'pdf_print_fields_when_empty' => ['boolean' => 'bool|nullable'],
				],
				'width' => ['1-3@m']
			],

			//            'interventions' => [
			//                'translationPrefix' => 'filecabinet::fields',
			//                'fields' => [
			//                    'prettyInterventions' => [
			//                        'type' => 'textarea',
			//                        'displayMode' => 'show',
			//                        'showLabel' => false,
			//                        'rules' => []
			//                    ]
			//                ],
			//                'width' => ['1-3@m']
			//            ],
			'stats' => [
				'translationPrefix' => 'filecabinet::fields',
				'fields' => [
					'dossiersCount' => [
						'type' => 'number',
						'displayMode' => 'show',
						'rules' => []
					]
				],
				'width' => ['1-3@m']
			]
		]);
	}
}
