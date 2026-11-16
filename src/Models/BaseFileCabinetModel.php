<?php

namespace IlBronza\FileCabinet\Models;

use IlBronza\CRUD\Models\PackagedBaseModel;
use IlBronza\CRUD\Traits\Model\CRUDUseUlidKeyTrait;

class BaseFileCabinetModel extends PackagedBaseModel
{
	use CRUDUseUlidKeyTrait;
	use \IlBronza\AccountManager\Models\Traits\HasModelRoleActions;

    public function getAccessEditUrl(): ?string
    {
        return \IlBronza\FileCabinet\Helpers\AccessSettings::url($this);
    }

    public $incrementing = false;
    protected $keyType = 'string';

	static $packageConfigPrefix = 'filecabinet';
}