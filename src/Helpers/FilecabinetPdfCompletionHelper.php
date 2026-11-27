<?php

namespace IlBronza\FileCabinet\Helpers;

use IlBronza\FileCabinet\Models\Filecabinet;
use Illuminate\Support\Collection;

class FilecabinetPdfCompletionHelper
{
	/**
	 * Campi obbligatori ancora vuoti nei moduli che finiscono nel PDF
	 * (schedario e figli, saltando i moduli nascosti dalla stampa).
	 */
	static function missingRequiredRows(Filecabinet $filecabinet) : Collection
	{
		$missing = collect();

		foreach ($filecabinet->getPdfDossiers() as $dossier)
			foreach ($dossier->getDossierrows() as $dossierrow)
				if ($dossierrow->isFormfieldRequired() && ! $dossierrow->isCompleted())
					$missing->push($dossierrow);

		foreach ($filecabinet->getChildren() as $child)
			$missing = $missing->merge(static::missingRequiredRows($child));

		return $missing;
	}

	static function describe(Collection $dossierrows) : string
	{
		return $dossierrows
			->map(fn ($dossierrow) => $dossierrow->getDossier()->getForm()->getName() . ' / ' . $dossierrow->getName())
			->unique()
			->implode(', ');
	}
}
