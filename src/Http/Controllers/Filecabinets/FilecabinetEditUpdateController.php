<?php

namespace IlBronza\FileCabinet\Http\Controllers\Filecabinets;

use IlBronza\CRUD\Traits\CRUDEditUpdateTrait;
use IlBronza\FileCabinet\Helpers\PopulationAccess;
use Illuminate\Http\Request;

class FilecabinetEditUpdateController extends FilecabinetCRUD
{
    use CRUDEditUpdateTrait;

    public $allowedMethods = ['edit', 'update'];

    public function getGenericParametersFile(): ?string
    {
        return config('filecabinet.models.filecabinet.parametersFiles.edit');
    }

    public function edit(string $filecabinet)
    {
        $filecabinet = $this->findModel($filecabinet);
        PopulationAccess::authorize($filecabinet, true);

        return $this->_edit($filecabinet);
    }

    public function update(Request $request, string $filecabinet)
    {
        return $this->_update($request, $this->findModel($filecabinet));
    }
}
