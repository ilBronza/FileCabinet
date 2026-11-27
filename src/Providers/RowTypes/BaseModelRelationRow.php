<?php

namespace IlBronza\FileCabinet\Providers\RowTypes;

use IlBronza\FileCabinet\Providers\RowTypes\Rows\FormrowSingleSelect;
use IlBronza\FormField\Fields\SelectFormField;
use IlBronza\FormField\FormField;

abstract class BaseModelRelationRow extends FormrowSingleSelect
{
	static $databaseField = 'text';

	public function getFormField() : FormField
	{
		return new SelectFormField();
	}

	/**
	 * Nel PDF e nelle viste stampa il nome del modello collegato (getShowValue)
	 * invece della sua chiave; se il modello non esiste piu ripiega sulla chiave.
	 */
	public function renderValueForView($value) : ?string
	{
		if (is_null($value) || $value === '')
			return null;

		// valori multipli: comportamento di prima
		if (is_array($value))
			return parent::renderValueForView($value);

		$label = $this->getShowValue($value);

		// niente e(): come gli altri select, l'escape lo fanno le viste che lo richiedono
		return (string) (($label === null || $label === '') ? $value : $label);
	}
}