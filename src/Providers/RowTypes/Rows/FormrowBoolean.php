<?php

namespace IlBronza\FileCabinet\Providers\RowTypes\Rows;

use IlBronza\FileCabinet\Providers\RowTypes\BaseRow;
use IlBronza\FileCabinet\Providers\RowTypes\FormrowWithSpecialParametersInterface;
use IlBronza\FileCabinet\Providers\RowTypes\SpecialParametersTrait;
use IlBronza\FileCabinet\Providers\RowTypes\StandardCheckFieldValidityParametersTrait;
use IlBronza\FormField\Fields\BooleanFormField;
use IlBronza\FormField\FormField;

class FormrowBoolean extends BaseRow implements FormrowWithSpecialParametersInterface
{
	static public $datatableFieldString = 'boolean';
	use StandardCheckFieldValidityParametersTrait;
	use SpecialParametersTrait;

	static $fieldType = 'boolean';
	static $databaseField = 'boolean';

	public function getDefaultRules() : array
	{
		return [
			'boolean'
		];
	}

	public function transformValue(mixed $databaseValue) : ? bool
	{
		return $databaseValue;
	}

	/**
	 * Testi di default per vero, falso e non definito (null).
	 * null per render_null lascia vuoto il valore non definito.
	 */
	static array $defaultRenderTexts = [
		'render_true' => 'Sì',
		'render_false' => 'No',
		'render_null' => null,
	];

	public function renderValueForView($value) : ?string
	{
		if ($value === null)
			$parameterName = 'render_null';
		else
			$parameterName = $value ? 'render_true' : 'render_false';

		return $this->getModel()->getSpecialParameter(
			$parameterName,
			$this->getConfigRenderText($parameterName)
		);
	}

	private function getConfigRenderText(string $parameterName) : ?string
	{
		return config(
			'filecabinet.formrows.boolean.' . $parameterName,
			static::$defaultRenderTexts[$parameterName]
		);
	}

	public function getValidationRulesArrayFromSpecialParametersArray() : array
	{
		return [];
	}

	public function getSpecialParametersFieldsetParameters() : array
	{
		$fields = [];

		foreach (array_keys(static::$defaultRenderTexts) as $parameterName)
			$fields[$parameterName] = [
				'type' => 'text',
				'rules' => 'string|nullable|max:255',
				'value' => $this->getModel()->getSpecialParameter($parameterName),
				// '' e non null: con null FormField mostrerebbe la chiave di traduzione come placeholder
				'placeholder' => $this->getConfigRenderText($parameterName) ?? '',
				'tooltip' => 'filecabinet::fields.boolean_render_override_help',
			];

		return [
			'parameters' => [
				'translationPrefix' => 'filecabinet::fields',
				'fields' => $fields,
			],
		];
	}

	public function getFormField() : FormField
	{
		return new BooleanFormField();
	}
}
