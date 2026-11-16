<?php

namespace IlBronza\FileCabinet\Http\Controllers\Formrows;

use IlBronza\CRUD\Traits\CRUDFlatSortingTrait;
use Illuminate\Http\Request;

class FormrowReorderController extends FormrowCRUD
{
	use CRUDFlatSortingTrait {
        storeMassReorder as protected storeAuthorizedReorder;
    }

    public function storeMassReorder(Request $request)
    {
        $this->validateRequest($request);
        foreach ($this->getModelClass()::whereKey(array_keys($request->indexes))->get() as $field)
            \IlBronza\FileCabinet\Helpers\HierarchyAccess::authorize($field, 'write');

        return $this->storeAuthorizedReorder($request);
    }

    public $allowedMethods = ['storeMassReorder'];
}
