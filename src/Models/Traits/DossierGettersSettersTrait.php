<?php

namespace IlBronza\FileCabinet\Models\Traits;

use Auth;
use Carbon\Carbon;
use IlBronza\FileCabinet\Helpers\DossierCreatorHelper;
use IlBronza\FileCabinet\Models\Dossierrow;
use IlBronza\FileCabinet\Models\Formrow;
use Illuminate\Support\Collection;

trait DossierGettersSettersTrait
{
	public function hasUpdateEditor() : bool
	{
		if(isset($this->updateEditor))
			return $this->updateEditor;

		return config('filecabinet.updateEditor', true);
	}

	public function getRowByName(string $rowName) : Dossierrow
	{
		if(! $this->relationLoaded('dossierrows'))
		{
			if($result = $this->dossierrows()->byFormrowName($rowName)->orderByDesc('created_at')->first())
				return $result;

			dd($rowName);
		}

		$formrow = $this->formrows()->where('name', $rowName)->first();

		if($result = ($this->filterDossierrowsByFormrow($formrow)))
			return $result;

		return $this->dossierrows()->byFormrowName($rowName)->orderByDesc('created_at')->first();
	}

	public function getDossierrowByDossierrowId(string $dossierrowId) : Dossierrow
	{
		if($this->relationLoaded('dossierrows'))
			if($dossierrow = $this->dossierrows->firstWhere('id', $dossierrowId))
				return $dossierrow;

		return $this->dossierrows()->find($dossierrowId);
	}

	public function getDossierrowByFormrowSlug(string $formrowSlug)
	{
		if(! $this->relationLoaded('dossierrows'))
			return $this->dossierrows()->byFormrowSlug($formrowSlug)->orderByDesc('created_at')->first();

		$formrow = $this->formrows()->where('slug', $formrowSlug)->first();

		if($result = ($this->filterDossierrowsByFormrow($formrow)))
			return $result;

		return $this->dossierrows()->byFormrowSlug($formrowSlug)->orderByDesc('created_at')->first();
	}

	public function getDossierrowByFormrow(Formrow $formrow) : Dossierrow
	{
		if($this->relationLoaded('dossierrows'))
			if($result = $this->getDossierrows()->firstWhere('formrow_id', $formrow->getKey()))
				return $result;

		if($result = $this->dossierrows()->byFormrow($formrow)->first())
			return $result;

		$this->dossierrows()->save(
			$dossierrow = DossierCreatorHelper::makeDossierrowFromFormrow(
				$formrow
			)
		);

		return $dossierrow;
	}

	public function setNotPopulated(bool $save = true)
	{
		$this->populated_at = null;
		$this->populated_by = null;

		if($save)
			$this->save();

		if($save)
			foreach($this->getFilecabinets() as $filecabinet)
				$filecabinet->checkPopulation();		
	}

	public function setPopulated(bool $save = true)
	{
		$this->populated_at = Carbon::now();
		$this->populated_by = Auth::id();

		if($save)
			$this->save();

		foreach($this->getFilecabinets() as $filecabinet)
			$filecabinet->checkPopulation();
	}

	public function getPopulatedAt() : ? Carbon
	{
		return $this->populated_at;
	}

	public function getName() : ? string
	{
		return $this->getForm()->getName();
	}

	public function getNameAttribute() : string
	{
		return $this->getName();
	}

	public function getDescription() : ? string
	{
		return $this->getForm()->getDescription();
	}

	public function getUpdatedAt() : ? Carbon
	{
		return $this->updated_at;
	}

	public function getCreatedAt() : ? Carbon
	{
		return $this->created_at;
	}

	public function getMustBeUpdatedAt() : ? Carbon
	{
		return $this->must_be_updated_at;
	}

	public function setFieldsUpdated()
	{
		return $this->_customSetter('must_be_updated_at', null, true);
	}

	/**
	 * @param  \Illuminate\Database\Eloquent\Model|object|\Illuminate\Database\Eloquent\Relations\HasMany|null  $formrow
	 *
	 * @return mixed
	 */
	public function filterDossierrowsByFormrow(Formrow $formrow)
	{
		return $this->getDossierrows()->sortByDesc('created_at')->first(function ($item) use ($formrow)
		{
			return $item->formrow_id == $formrow->getKey();
		});
	}

	public function getValueByFormrow(Formrow $formrow)
	{
        if (! \IlBronza\FileCabinet\Helpers\HierarchyAccess::allows($this, 'read')
            || ! \IlBronza\FileCabinet\Helpers\HierarchyAccess::allows($formrow, 'read'))
            return null;
		return $this->getDossierrowByFormrow($formrow)?->getValue();
	}

	public function renderValueByFormrow(Formrow $formrow) : ?string
	{
        if (! \IlBronza\FileCabinet\Helpers\HierarchyAccess::allows($this, 'read')
            || ! \IlBronza\FileCabinet\Helpers\HierarchyAccess::allows($formrow, 'read'))
            return null;
		return $this->getDossierrowByFormrow($formrow)?->renderFormfieldValue();
	}

	public function setValueByFormrow(Formrow $formrow, mixed $value, bool $validate = false)
	{
		return $this->getDossierrowByFormrow($formrow)->storeRowValue($value, true);
	}

	public function pushValueByFormrow(Formrow $formrow, mixed $value, bool $validate = false)
	{
		return $this->getDossierrowByFormrow($formrow)->pushRowValue($value, true);
	}

	public function hasFiles() : Bool
	{
		foreach(\IlBronza\FileCabinet\Helpers\HierarchyAccess::visible($this->getDossierrows()) as $dossierrow)
			if($dossierrow->isFileType())
				if($dossierrow->getFilePath())
					return true;

		return false;
	}

	public function getFilesDossierrows() : Collection
	{
		$result = collect();

		foreach(\IlBronza\FileCabinet\Helpers\HierarchyAccess::visible($this->getDossierrows()) as $dossierrow)
			if($dossierrow->isFileType())
				if($dossierrow->getFilePath())
					$result->push($dossierrow);

		return $result;
	}
}

