<?php

namespace IlBronza\FileCabinet\Http\Controllers;

use IlBronza\CRUD\CRUD;
use IlBronza\CRUD\Http\Controllers\BasePackageTrait;

class CRUDFileCabinetPackageController extends CRUD
{
    use BasePackageTrait;

    static $packageConfigPrefix = 'filecabinet';

    public function findModel(string $key, array $relations = []): ?\Illuminate\Database\Eloquent\Model
    {
        $model = $this->getFindModelQuery($key, $relations)->find($key);
        abort_unless($model, 404);
        $this->setModel($model);
        if ($model instanceof \IlBronza\FileCabinet\Models\Filecabinet
            || $model instanceof \IlBronza\FileCabinet\Models\Dossier
            || $model instanceof \IlBronza\FileCabinet\Models\Dossierrow) {
            $action = request()->route()?->getActionMethod();
            $write = ! request()->isMethod('GET') && ! request()->isMethod('HEAD');
            $write = $write || in_array($action, ['createNewInstance', 'updateFields'], true);
            \IlBronza\FileCabinet\Helpers\PopulationAccess::authorize($model, $write);
        }
        return $model;
    }
}
