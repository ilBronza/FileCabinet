<?php

namespace IlBronza\FileCabinet\Models;

use Carbon\Carbon;
use IlBronza\CRUD\Traits\Media\InteractsWithMedia;
use IlBronza\FileCabinet\Helpers\DossierrowFileHelper;
use IlBronza\FileCabinet\Helpers\DossierrowStatusHelper;
use IlBronza\FileCabinet\Helpers\DossierStatusHelper;
use IlBronza\FileCabinet\Providers\RowTypes\BaseRow;
use IlBronza\FormField\Helpers\FormFieldsProvider\FormfieldParametersHelper;
use IlBronza\FormField\Interfaces\DatatableFieldModelCompatibilityInterface;
use IlBronza\FormField\Interfaces\FormfieldModelCompatibilityInterface;
use IlBronza\Schedules\Traits\InteractsWithSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Validator;
use Spatie\MediaLibrary\HasMedia;

use function config;

class Dossierrow extends BaseFileCabinetModel implements FormfieldModelCompatibilityInterface, DatatableFieldModelCompatibilityInterface, HasMedia
{
	use InteractsWithMedia;
	use InteractsWithSchedule;

	static $modelConfigPrefix = 'dossierrow';
	static $deletingRelationships = [];

	public function scopeByFormrowName($query, string $formrowName)
	{
		$query->whereHas('formrow', function ($query) use ($formrowName)
		{
			$query->where('name', $formrowName);
		});
	}

	public function getCreateNewInstanceUrl() : string
	{
		return $this->getKeyedRoute('createNewInstance');
	}

	public function getNameForDisplayRelation()
	{
		return cache()->remember(
			$this->cacheKey('getNameForDisplayRelation'), 3600 * 24, function ()
		{
			if (! $this->getDossierable())
				return null;

			if (! $this->getFormrow())
				return null;

			return "{$this->getFormrow()?->getNameForDisplayRelation()} - {$this->getDossierable()->getName()}";
		}
		);
	}

    // Shared CRUD media routes call these methods outside FileCabinet's middleware.
    public function userCanSee($user = null): bool
    {
        return auth()->check() && \IlBronza\FileCabinet\Helpers\PopulationAccess::canRead($this);
    }

    public function userCanUpdate($user = null): bool
    {
        return auth()->check() && \IlBronza\FileCabinet\Helpers\PopulationAccess::canUpdate($this);
    }

    public function userCanDelete($user = null): bool
    {
        return auth()->check() && \IlBronza\FileCabinet\Helpers\PopulationAccess::canDelete($this);
    }

	public function getName() : ?string
	{
		return $this->getFormrow()?->getName() ?? '-';
	}

	/** END INTERFACE FormfieldModelCompatibilityInterface methods **/

	public function getUpdateUrl(array $data = [])
	{
		return $this->getDossier()->getUpdateUrl();
	}

	public function getAjaxDeleteInstanceUrl() : string
	{
        if (! \IlBronza\FileCabinet\Helpers\HierarchyAccess::allows($this, 'delete'))
            return '';
		return $this->getKeyedRoute('destroy');
	}

	public function getShowUrl(array $data = [])
	{
		return $this->getDossier()->getShowUrl();
	}

	public function isFileType()
	{
		return $this->getFormrow()->isFileType();
	}

	public function getDownloadFileUrl() : string
	{
		if (! $this->isFileType())
			return null;

		return $this->getKeyedRoute('downloadFile');
	}

	public function getShowFileUrl() : string
	{
		if (! $this->isFileType())
			return null;

		return $this->getKeyedRoute('showFile');
	}

	public function getFilePath()
	{
		return DossierrowFileHelper::getFilePath($this);
	}

	public function getDossierable() : ?Model
	{
		return $this->getDossier()?->getDossierable();
	}

	public function getDossier() : Dossier
	{
		return $this->dossier;
	}

	public function getFormrow() : ?Formrow
	{
		if ($this->formrow)
			return $this->formrow;

		throw new \Exception('manca la formrow con questo id: ' . $this->formrow_id);
	}

	public function scopeByFormrowSlug($query, string $formrowSlug)
	{
		$query->whereHas('formrow', function ($query) use ($formrowSlug)
		{
			$query->where('slug', $formrowSlug);
		});
	}

	public function scopeByFormrow($query, Formrow $formrow)
	{
		$query->where('formrow_id', $formrow->getKey());
	}

	public function getRepeatableFormfieldAjaxUrl() : string
	{
		return $this->getKeyedRoute('addInstance');
	}

	public function getNameAttribute() : ?string
	{
		return $this->getName();
	}

	public function formrow() : BelongsTo
	{
		return $this->belongsTo(Formrow::getProjectClassName());
	}

	public function getFormrowId() : string
	{
		return $this->formrow_id;
	}

	public function dossier() : BelongsTo
	{
		return $this->belongsTo(Dossier::getProjectClassName());
	}

	public function getDatabaseField()
	{
		return $this->getRowType()->getDatabaseField();
	}

	public function getRowType() : BaseRow
	{
		$type = $this->getFormrow()->getRowType();
		$type->setDossierrow($this);
		return $type;
	}

	public function emptyRowValue()
	{
		return $this->getRowType()->emptyRowValue(
			$this
		);
	}

	public function pushRowValue(mixed $value, bool $validate = false) : bool
	{
		if (! $this->getValue())
			return $this->storeRowValue($value, $validate);

		$newDossierrow = $this->replicate();

		return $newDossierrow->storeRowValue($value, $validate);
	}

	public function getValue() : mixed
	{
		return $this->getFormfieldValue();
	}

	public function setValue($value)
	{
		return $this->getRowType()->setDossierrowValue(
			$this, $value
		);
	}

	public function getFormfieldValue() : mixed
	{
		try
		{
			return $this->getRowType()->getDossierrowValue(
				$this
			);
		}
		catch (\TypeError $e)
		{
			return $e->getMessage();
		}
	}

	public function getFormfieldName() : string
	{
		return $this->getKey();
		//		return $this->getFormrow()->getFormfieldName();
	}

	public function getFormfieldLabel() : string
	{
		return $this->getFormrow()->getFormfieldLabel();
	}

	public function getFormfieldPlaceholder(Model $model) : ?string
	{
		return $this->getFormrow()->getFormfieldPlaceholder($this->getDossierable());
	}

	public function isFormfieldRequired() : bool
	{
		return $this->getFormrow()->isFormfieldRequired();
	}

	public function isFormfieldDisabled() : bool
	{
		return $this->getFormrow()->isFormfieldDisabled();
	}

	public function getFormfieldRules() : array
	{
		return $this->getFormrow()->getFormfieldRules($this);
	}

	public function getFormfieldRepeatable() : bool
	{
		return $this->getFormrow()->getFormfieldRepeatable();
	}

	// public function getFormField() : FormField
	// {
	// 	return $this->getRowType()->getFormField();
	// }

	public function getFormfieldTranslatedTooltip() : ?string
	{
		return $this->getFormrow()->getFormfieldTranslatedTooltip();
	}

	public function getFormfieldProblems() : array
	{
		if (! $this->getRowType()->isAvailable())
			return [$this->getRowType()->message];

		$formrow = $this->getFormrow();

		if ($formrow->slug != 'test-decimale')
			return [];

		return DossierStatusHelper::checkDossierrowComplianceProblems($this);
	}

	public function isFormfieldMultiple() : bool
	{
		$formrow = $this->getFormrow();

		$formrow->dossierrow = $this;

		return $formrow->isFormfieldMultiple();
	}

	public function getFormfieldRelationName() : ?string
	{
		return $this->getFormrow()->getFormfieldRelationName();
	}

	public function getFormfieldRoles() : ?array
	{
		return $this->getFormrow()->getFormfieldRoles();
	}

	/** START INTERFACE FormfieldModelCompatibilityInterface methods **/
	public function getFormfieldType() : string
	{
		return $this->getFormrow()->getFormfieldType();
	}

	/** END INTERFACE DatatableFieldModelCompatibilityInterface methods **/

	/** START INTERFACE DatatableFieldModelCompatibilityInterface methods **/

	public function getDatatableFieldTypeString() : string
	{
		return $this->getFormrow()->getDatatableFieldTypeString();
	}

	public function storeRowValue(mixed $value, bool $validate = false) : bool
	{
		if ($validate)
			$this->validateRowValue($value);

		return $this->getRowType()->storeDossierrow(
			$this, $value, $validate
		);
	}

	public function validateRowValue(mixed $value)
	{
		$fieldname = $this->getFormfieldName();

		$rules = FormfieldParametersHelper::getValidationRulesFromModel($this);

		$validator = Validator::make([
			'value' => $value
		], [
			'value' => $rules
		]);

		if ($validator->fails())
			throw new \Exception(implode(" . ", [
				'errore in questo campo del dossier: ' . $this->getName(),
				'valore' . json_encode($value),
				json_encode($validator->getMessageBag()->getMessages()),
				json_encode($rules)
			]));
	}

	public function isCompleted() : bool
	{
		if (! $this->getRowType()->isAvailable())
			return false;

		if (! $this->isFormfieldRequired())
			return true;

		return $this->getValue() !== null;
	}

	public function isRepeatable() : bool
	{
		return $this->getFormrow()->isRepeatable();
	}

	public function isMissing() : bool
	{
		if (! $this->getRowType()->isAvailable())
			return true;

		if (! $this->isFormfieldRequired())
			return false;

		if ($this->isPopulated())
			return false;

		return true;
	}

	public function isPopulated() : bool
	{
		if (! $this->getRowType()->isAvailable())
			return false;

		return $this->getValue() !== null;
	}

	public function getShowValue() : mixed
	{
		return $this->getRowType()->getShowValue(
			$this->getFormfieldValue()
		);
	}

	public function getCurrentDate() : Carbon
	{
		return Carbon::now();
	}

	public function renderFormfieldValue() : ?string
	{
		return $this->getRowType()->renderValueForView(
			$this->getFormfieldValue()
		);
	}

	public function isFormfieldReadOnly() : bool
	{
		return $this->getFormrow()->isReadOnly();
	}

	public function getStatus()
	{
		return DossierrowStatusHelper::getStatus($this);
	}

	public function hasUpdateEditor() : ? bool
	{
		return $this->getDossier()?->hasUpdateEditor();
	}

	public function getSortingIndex()
	{
		return cache()->remember(
			$this->cacheKey('getSortingIndex'),
			3600,
			function()
			{
				return $this->getFormrow()->getSortingIndex();
			}
		);
	}
}
