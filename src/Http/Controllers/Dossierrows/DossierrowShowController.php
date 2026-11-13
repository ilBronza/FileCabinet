<?php

namespace IlBronza\FileCabinet\Http\Controllers\Dossierrows;

use IlBronza\CRUD\Traits\CRUDRelationshipTrait;
use IlBronza\CRUD\Traits\CRUDShowTrait;
use IlBronza\FileCabinet\Http\Controllers\Dossierrows\DossierrowCRUD;

class DossierrowShowController extends DossierrowCRUD
{
    use CRUDShowTrait;
    use CRUDRelationshipTrait;

    public $allowedMethods = ['show', 'possibleValues'];

    public function possibleValues(string $dossierrow)
    {
        $row = $this->findModel($dossierrow);
        abort_unless($row->getRowType()->isAvailable() && (method_exists($row, 'getFormfieldPossibleValuesArray') || $row->getRowType()->hasValuesList()), 422);
        return response()->json(['list' => method_exists($row, 'getFormfieldPossibleValuesArray')
            ? $row->getFormfieldPossibleValuesArray() : $row->getRowType()->getPossibleValuesArray()]);
    }

    public function getGenericParametersFile() : ? string
    {
        //FormShowFieldsetsParameters
        return config("filecabinet.models.{$this->configModelClassName}.parametersFiles.show");
    }

    public function getRelationshipsManagerClass()
    {
        //FormRelationManager
        return config("filecabinet.models.{$this->configModelClassName}.relationshipsManagerClasses.show");
    }

    public function show(string $dossierrow)
    {
        $dossierrow = $this->findModel($dossierrow);

        return $this->_show($dossierrow);
    }
}
