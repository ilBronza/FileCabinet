<?php

namespace IlBronza\FileCabinet\Models\Traits;

use IlBronza\Category\Models\Category;
use IlBronza\FileCabinet\Models\Dossier;
use IlBronza\FileCabinet\Models\DossierFilecabinet;
use IlBronza\FileCabinet\Models\FilecabinetTemplate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;

trait FilecabinetRelationsTrait
{
	public function filecabinetTemplate() : BelongsTo
	{
		return $this->belongsTo(FilecabinetTemplate::getProjectClassName());
	}

	public function getFilecabinetTemplate() : ? FilecabinetTemplate
	{
		return $this->filecabinetTemplate;
	}

	public function category() : BelongsTo
	{
		return $this->belongsTo(Category::getProjectClassName());
	}

	public function getCategory() : Category
	{
		return $this->category;
	}

	public function filecabinetable() : MorphTo
	{
		return $this->morphTo();
	}

	public function getFilecabinetable() : ? Model
	{
		return $this->filecabinetable;
	}

	public function dossiers() : BelongsToMany
	{
		return $this->belongsToMany(
			Dossier::getProjectClassName(),
			config('filecabinet.models.dossierFilecabinet.table')
		)->using(DossierFilecabinet::getProjectClassName())->wherePivotNull('deleted_at');
	}

	public function getDossiers() : Collection
	{
		return $this->dossiers;
	}	
}