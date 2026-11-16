<?php

namespace IlBronza\FileCabinet\Models\Traits;

use IlBronza\FileCabinet\Helpers\DossierrowFormFieldHelper;
use IlBronza\FormField\Helpers\FormFieldsProvider\FormfieldParametersHelper;
use IlBronza\Form\Form as IbForm;
use Illuminate\Support\Collection;

use Illuminate\Support\Str;

use function collect;
use function count;
use function dd;
use function get_class_methods;

trait DossierHtmlFormTrait
{
	public function getDossierValidationRuleByFormrowSlug(string $formrowSlug)
	{
		return $this->getRulesByDossierrows(
			collect([
				$this->getDossierrowByFormrowSlug($formrowSlug)
			])
		);
	}
	public function getDossierValidationRuleByDossierrowId(string $dossierrowId)
	{
		return $this->getRulesByDossierrows(
			collect([
				$this->getDossierrowByDossierrowId($dossierrowId)
			])
		);
	}

	public function getDossierValidationRules() : array
	{
		return $this->getRulesByDossierrows(
			$this->getDossierrows()
		);
	}

	private function getFormFields() : Collection
	{
		$result = collect();

		$previousFormrowId = null;

		foreach(\IlBronza\FileCabinet\Helpers\HierarchyAccess::visible($this->getSortedDossierrows()) as $dossierrow)
		{
			if(($previousFormrowId)&&($previousFormrowId != $dossierrow->getFormrowId()))
				$formField->setLastOfType();

			$formField = DossierrowFormFieldHelper::createFieldFromDossierrow($dossierrow);

			if($previousFormrowId != $dossierrow->getFormrowId())
				$formField->setFirstOfType();
			
			$previousFormrowId = $dossierrow->getFormrowId();

			$result->push($formField);
		}

		if($formField ?? null)
			$formField->setLastOfType();

		return $result;
	}

	private function buildIbForm() : IbForm
	{
		$ibForm = new IbForm;

		$ibForm->setModel($this);

        $panel = new \IlBronza\FileCabinet\Helpers\PopulationPanel('dossier:' . $this->getKey());
        $ibForm->setCollapsible()
            ->setCollapseTargetId($panel->getCollapseTargetId())
            ->setCollapseStateKey($panel->getCollapseStateKey());
        $ibForm->addHtmlClass('filecabinet-dossier-form');
        $ibForm->addCardClasses(['filecabinet-dossier-card']);
        $ibForm->addExtraView('outherTop', 'filecabinet::dossiers.population._assets');

		$ibForm->addHtmlClass(
			Str::slug($this->getName())
		);

		$ibForm->setTitle(trim($this->getDisplaySortingIndex() . ' ' . $this->getName()));

		$ibForm->setUpdateEditor(
			$this->hasUpdateEditor()
		);

		if($description = $this->getDescription())
			$ibForm->setIntro($description);

		$ibForm->setCard();

		if(\IlBronza\FileCabinet\Helpers\PopulationAccess::canUpdate($this) && $this->mustBeUpdated())
			$ibForm->addNavbarButton(
				$this->getUpdateFieldsButton()
			);

		if(\IlBronza\FileCabinet\Helpers\PopulationAccess::canUpdate($this) && $this->isRepeatable())
			$ibForm->addNavbarButton(
				$this->getCreateNewInstanceButton()
			);

		$ibForm->setAction($this->getUpdateUrl());
		$ibForm->setMethod('PUT');

		$ibForm->hasShowLink(false);

		if (\IlBronza\FileCabinet\Helpers\PopulationAccess::canUpdate($this) && ($version = $this->getPopulationVersion())) {
            $ibForm->addFormField(\IlBronza\FormField\Helpers\FormFieldsProvider\FormFieldsProvider::createByNameParameters('_population_version', [
                'type' => 'hidden', 'value' => $version, 'rules' => ['nullable', 'string'],
            ]));
        }

        $ibFormFields = $this->getFormFields();

		foreach($ibFormFields as $ibFormField)
			$ibForm->addFormField($ibFormField);

		return $ibForm;
	}

	public function getIbForm() : IbForm
	{
		if($this->ibForm)
			return $this->ibForm;

		$this->ibForm = $this->buildIbForm();

		return $this->ibForm;
	}

	/**
	 * @return array
	 */
	public function getRulesByDossierrows(Collection $dossierrows) : array
	{
		$result = [];

		foreach ($dossierrows as $dossierrow)
		{
			if (! \IlBronza\FileCabinet\Helpers\HierarchyAccess::allows($dossierrow, 'write') || $dossierrow->isFormfieldReadOnly())
				continue;
			$fieldname = $dossierrow->getFormfieldName();

			$rules = FormfieldParametersHelper::getValidationRulesFromModel($dossierrow);

			if ($dossierrow->isFileType())
				if (count($dossierrow->getMedia("*")) > 0)
					$rules = 'nullable';

			$result[$fieldname] = $rules;
		}

		return $result;
	}

}
