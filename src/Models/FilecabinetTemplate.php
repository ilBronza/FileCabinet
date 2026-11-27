<?php

namespace IlBronza\FileCabinet\Models;

use IlBronza\Category\Models\Category;
use IlBronza\Category\Traits\InteractsWithCategoryStandardMethodsTrait;
use IlBronza\Category\Traits\InteractsWithCategoryTrait;
use IlBronza\CRUD\Traits\Media\InteractsWithMedia;
use IlBronza\FileCabinet\Models\BaseFileCabinetModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class FilecabinetTemplate extends BaseFileCabinetModel implements HasMedia
{
	use InteractsWithMedia;
	use InteractsWithCategoryTrait;
	use InteractsWithCategoryStandardMethodsTrait;

	static $modelConfigPrefix = 'filecabinetTemplate';
	static $deletingRelationships = [];

	protected $casts = [
		'models' => 'json'
	];

	public function hasForcedPopulation() : bool
	{
		return true;
	}

	public function getPdfTitle() : ? string
	{
		return $this->pdf_title ?? $this->getName();
	}

	public function hasForcedConsecutiveness() : bool
	{
		return !! $this->force_consecutiveness;
	}

	public function getEditPdfTemplateUrl()
	{
		return $this->getKeyedRoute('managePdfTemplate');
	}

	public function mustPrintMenu() : bool
	{
		return !! $this->pdf_print_menu;
	}

	public function getPdfImage() : ? Media
	{
		return $this->getMedia('pdf_image')->first();
	}

	const PDF_REQUIRED_FIELDS_MISSING_MODES = ['none', 'warning', 'error'];

	/**
	 * Cosa fare nel PDF se mancano campi obbligatori: 'warning' (banner), 'error' (PDF bloccato) o null.
	 * Se il template non lo imposta vale filecabinet.pdf.required_fields_missing.
	 */
	public function getPdfRequiredFieldsMissingMode() : ? string
	{
		$mode = $this->pdf_required_fields_missing ?: config('filecabinet.pdf.required_fields_missing');

		return in_array($mode, ['warning', 'error'], true) ? $mode : null;
	}
}
