<?php

namespace IlBronza\FileCabinet\Http\Controllers\Dossiers;

use IlBronza\CRUD\Helpers\CrudRequestHelper;
use IlBronza\CRUD\Helpers\FileUpdaterHelpers\MediaAssociatorHelper;
use IlBronza\CRUD\Helpers\MediaPathGenerators\FileUpdaterHelper;
use IlBronza\CRUD\Traits\CRUDUpdateTrait;
use IlBronza\FileCabinet\Helpers\DossierPopulatorEditorHelper;
use IlBronza\FileCabinet\Helpers\DossierPopulatorHelper;
use IlBronza\FileCabinet\Models\Formrow;
use Illuminate\Http\Request;

use function config;
use function dd;
use function get_class_methods;

class DossierUpdateController extends DossierCRUD
{
	static $formFields = [
		'common' => [
			'default' => []
		]
	];

	use CRUDUpdateTrait;
    public $allowedMethods = ['update'];

	public function hasOriginalFilenameGenerator(string $mediaNameGeneratorHelperKey) : bool
	{
		return $mediaNameGeneratorHelperKey == 'originalFilename';
	}

	public function storeFile(Request $request)
	{
        $row = $this->dossier->dossierrows()->findOrFail($request->fieldname);
        \IlBronza\FileCabinet\Helpers\PopulationAccess::authorize($row, 'write');
		if (method_exists($this->dossier, 'storeUploadedFile')) {
            $result = $this->dossier->storeUploadedFile($request);
            if ($result !== null)
                return $result;
        }

        $fieldname = $request->fieldname;

		$request->validate([
			'file' => 'required|file',
			'fieldname' => 'string|required',
			'index' => 'nullable|numeric',
			'uuid' => 'string|nullable',
			'multiple' => 'boolean|nullable'
		]);

		$dossierrow = $this->dossier->dossierrows()->where('id', $fieldname)->first();

		$formrow = $dossierrow->getFormrow();

		if(! $mediaNameGeneratorHelperKey = $formrow->getSpecialParameter('nameType'))
			throw new \Exception('La riga non è configurata correttamente. Scegliere un tipo di generatore di nomi per i file');

		$parameters = [
			'multiple' => false,
			'attributeName' => 'string',
		];

		if(! $this->hasOriginalFilenameGenerator($mediaNameGeneratorHelperKey))
		{
			$mediaNameGenerator = config('filecabinet.media.mediaNameGenerators.' . $formrow->getSpecialParameter('nameType'));
			$nameGenerator = new $mediaNameGenerator($dossierrow, $formrow, $request->file('file'));
			$parameters['filename'] = $nameGenerator->generateName();
		}

		return MediaAssociatorHelper::associateFromRequest($dossierrow, 'file', $fieldname, null, $parameters);
	}

    public function update(Request $request, string $dossier)
    {
        $this->dossier = $this->findModel($dossier);
        \IlBronza\FileCabinet\Helpers\PopulationAccess::authorizeInput($this->dossier, $request);

		if(CrudRequestHelper::isFileUploadRequest($request))
			return $this->storeFile($request);

		if(CrudRequestHelper::isEditorUpdateRequest($request)) {
            abort_unless($this->dossier->hasUpdateEditor(), 403);
            return DossierPopulatorEditorHelper::populateByRequest($request, $this->dossier);
        }

		if(CrudRequestHelper::isEditorReadRequest($request))
		{
			dd('eccol');
		}

		$this->dossier->getPopulatorHelperClass()::populateByRequest($request, $this->dossier);

		if($request->expectsJson())
            return response()->json(['success' => true, 'version' => $this->dossier->fresh()->getPopulationVersion()]);
        if ($this->dossier->getPopulationVersion())
            return back();

		return redirect()->to($this->dossier->getDossierable()->getShowUrl());
    }
}
