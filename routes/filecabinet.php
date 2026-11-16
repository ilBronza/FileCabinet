<?php

use App\Http\Controllers\Registry\CrudDrivemodelController;
use IlBronza\FileCabinet\Facades\FileCabinet;

use IlBronza\FileCabinet\Models\Dossierrow;
use Illuminate\Support\Facades\Route;

Route::group([
	'middleware' => [
		'web',
		'auth',
        \IlBronza\FileCabinet\Http\Middleware\AuthorizeModelAccess::class,
	],
	'prefix' => 'filecabinet-manager',
	'as' => config('filecabinet.routePrefix'),
	'routeTranslationPrefix' => FileCabinet::getRouteTranslationPrefix(),
	],
	function()
	{
		$managerRoleMiddleware = 'role:' . implode('|', config('filecabinet.roles.manager'));

        Route::get('access/{type}/{key}/edit', [\IlBronza\FileCabinet\Http\Controllers\Access\ModelAccessController::class, 'edit'])
            ->middleware($managerRoleMiddleware)->name('access.edit');
        Route::put('access/{type}/{key}', [\IlBronza\FileCabinet\Http\Controllers\Access\ModelAccessController::class, 'update'])
            ->middleware($managerRoleMiddleware)->name('access.update');

		Route::group([
			'prefix' => 'filecabinet-templates',
			'middleware' => [$managerRoleMiddleware],
		], function()
		{
			Route::get('', [FileCabinet::getController('filecabinetTemplate', 'index'), 'index'])->name('filecabinetTemplates.index');
			Route::get('create', [FileCabinet::getController('filecabinetTemplate', 'create'), 'create'])->name('filecabinetTemplates.create');
			Route::post('', [FileCabinet::getController('filecabinetTemplate', 'store'), 'store'])->name('filecabinetTemplates.store');
			Route::get('{filecabinetTemplate}', [FileCabinet::getController('filecabinetTemplate', 'show'), 'show'])->name('filecabinetTemplates.show');
			Route::get('{filecabinetTemplate}/edit', [FileCabinet::getController('filecabinetTemplate', 'edit'), 'edit'])->name('filecabinetTemplates.edit');
			Route::put('{filecabinetTemplate}', [FileCabinet::getController('filecabinetTemplate', 'edit'), 'update'])->name('filecabinetTemplates.update');

			Route::delete('{filecabinetTemplate}/delete', [FileCabinet::getController('filecabinetTemplate', 'destroy'), 'destroy'])->name('filecabinetTemplates.destroy');
			
			Route::delete('filecabinetTemplate/{filecabinetTemplate}/delete-media/{media}', [FileCabinet::getController('filecabinetTemplate', 'deleteMedia'), 'deleteMedia'])
			     ->name('filecabinetTemplates.deleteMedia');


			Route::get('{filecabinetTemplate}/manage-pdf-template-code', [FileCabinet::getController('filecabinetTemplate', 'pdfTemplate'), 'edit'])->name('filecabinetTemplates.managePdfTemplate');
			
		});


		Route::group(['prefix' => 'filecabinets'], function() use ($managerRoleMiddleware)
		{
			Route::get('', [FileCabinet::getController('filecabinet', 'index'), 'index'])->name('filecabinets.index')
				->middleware($managerRoleMiddleware);

			Route::get('{filecabinet}/edit', [FileCabinet::getController('filecabinet', 'edit'), 'edit'])->name('filecabinets.edit')
				->middleware($managerRoleMiddleware);
			Route::put('{filecabinet}', [FileCabinet::getController('filecabinet', 'update'), 'update'])->name('filecabinets.update')
				->middleware($managerRoleMiddleware);


			//FilecabinetPdfController
			Route::get('{filecabinet}/generate-total-pdf', [FileCabinet::getController('filecabinet', 'pdf'), 'generateTotalPdf'])->name('filecabinets.generateTotalPdf');

			//FilecabinetPdfController
			Route::get('{filecabinet}/generate-partial-pdf', [FileCabinet::getController('filecabinet', 'pdf'), 'generatePartialPdf'])->name('filecabinets.generatePartialPdf');

			//FilecabinetPopulateController
			Route::get('{filecabinet}/populate', [FileCabinet::getController('filecabinet', 'populate'), 'populate'])->name('filecabinets.populate')
				;

			//FilecabinetShowController
			Route::get('{filecabinet}', [FileCabinet::getController('filecabinet', 'show'), 'show'])->name('filecabinets.show')
				;
		});

		Route::group(['prefix' => 'dossiers'], function()
		{
			Route::get('{dossier}/show-files', [FileCabinet::getController('dossier', 'showFiles'), 'showFiles'])->name('dossiers.showFiles');

			//DossierDownloadFileController
			Route::get('{dossier}/download-files', [FileCabinet::getController('dossier', 'downloadFiles'), 'downloadFiles'])->name('dossiers.downloadFiles');

			//DossierByModelCategoryController
			Route::get('model/{model}/{key}/by-category/{category}/table', [FileCabinet::getController('dossier', 'byModelCategory'), 'byModelCategory'])->name('dossiers.byModelCategory');

			//DossierByModelCategoryController
			Route::get('model/{model}/{key}/by-category/{category}/populate', [FileCabinet::getController('dossier', 'byModelCategory'), 'populateByModelCategory'])->name('dossiers.byModelCategory.populate');

			//DossierByModelFormController
			Route::get('model/{model}/{key}/by-form/{form}/table', [FileCabinet::getController('dossier', 'byModelForm'), 'byModelForm'])->name('dossiers.byModelForm');

			//DossierByFormIndexController
			Route::get('by-form/{form}', [FileCabinet::getController('dossier', 'byForm'), 'index'])->name('dossiers.byForm');

			//DossierUpdateFieldsController
			Route::get('{dossier}/update-fields', [FileCabinet::getController('dossier', 'updateFields'), 'updateFields'])->name('dossiers.updateFields');

			//DossierCreateNewInstanceController
			Route::get('{dossier}/create-new-instance', [FileCabinet::getController('dossier', 'createNewInstance'), 'createNewInstance'])->name('dossiers.createNewInstance')
				;

			Route::get('/asd-toto-rimuovere-create-new-instance', [FileCabinet::getController('dossier', 'createNewInstance'), 'createNewInstance'])->name('dossiers.create')
			;

			//DossierUpdateController
			Route::put('{dossier}/update', [FileCabinet::getController('dossier', 'update'), 'update'])->name('dossiers.update')
			;

			Route::get('{dossier}/populate', [FileCabinet::getController('dossier', 'populate'), 'populate'])->name('dossiers.populate')
			;

			Route::delete('{dossier}/delete', [FileCabinet::getController('dossier', 'destroy'), 'destroy'])->name('dossiers.destroy');


			Route::get('', [FileCabinet::getController('dossier', 'index'), 'index'])->name('dossiers.index');

			Route::get('{dossier}', [FileCabinet::getController('dossier', 'show'), 'show'])->name('dossiers.show')
			;

			Route::get('{dossier}/edit', [FileCabinet::getController('dossier', 'edit'), 'edit'])->name('dossiers.edit')
			;


			//			Route::get('get-fetcher-by-form/{$form}');
		});

		Route::group(['prefix' => 'dossierrows'], function()
		{
			Route::get('files-dossierrows', [FileCabinet::getController('dossierrow', 'files'), 'index'])->name('dossierrows.files.index');

			Route::delete('{dossierrow}/destroy', [FileCabinet::getController('dossierrow', 'destroy'), 'destroy'])->name('dossierrows.destroy');

			Route::get('{dossierrow}/show-file', [FileCabinet::getController('dossierrow', 'showFile'), 'showFile'])->name('dossierrows.showFile');

			Route::get('{dossierrow}/download-file', [FileCabinet::getController('dossierrow', 'downloadFile'), 'downloadFile'])->name('dossierrows.downloadFile');


			Route::get('{dossierrow}/create-new-instance', [FileCabinet::getController('dossierrow', 'createNewInstance'), 'createNewInstance'])->name('dossierrows.createNewInstance')
			;


			//DossierrowShowController
            Route::get('{dossierrow}/possible-values', [FileCabinet::getController('dossierrow', 'show'), 'possibleValues'])->name('dossierrows.possibleValues');

			Route::get('{dossierrow}', [FileCabinet::getController('dossierrow', 'show'), 'show'])->name('dossierrows.show');

			Route::get('{dossierrow}/edit', function($dossierrow)
			{
				$dossier = Dossierrow::with('dossier')->find($dossierrow)->dossier;

				return redirect()->to($dossier->getPopulateUrl());
			})->name('dossierrows.edit')
			;

			//DossierrowAddInstanceController
			Route::post('{dossierrow}/add-field-instance', [FileCabinet::getController('dossierrow', 'addInstance'), 'addInstance'])->name('dossierrows.addInstance')
			;

			Route::delete('dossierrow/{dossierrow}/delete-media/{media}', [FileCabinet::getController('dossierrow', 'deleteMedia'), 'deleteMedia'])
				->name('dossierrows.deleteMedia')
				;

			Route::get('', [FileCabinet::getController('dossierrow', 'index'), 'index'])->name('dossierrows.index');
		});

		Route::group(['prefix' => 'forms'], function()
		{
			Route::get('attach-to-model/model/{class}/id/{id}', [FileCabinet::getController('form', 'attachByModel'), 'index'])
			     ->name('forms.attachByModel.index')
			     ;
		});

		Route::group([
			'prefix' => 'forms',
			'middleware' => [$managerRoleMiddleware],
		], function()
		{
			Route::get('{form}/clone', [FileCabinet::getController('form', 'clone'), 'clone'])
				->name('forms.clone');


			// Route::get('{form}/merge-table', [FileCabinet::getController('form', 'mergeTable'), 'mergeTable'])
			// 	->name('forms.mergeTable');

			// Route::get('{form}/merge/{target}', [FileCabinet::getController('form', 'mergeForm'), 'mergeForm'])
			// 	->name('forms.mergeForm');

			// Route::post('{form}/merge/{target}', [FileCabinet::getController('form', 'merge'), 'merge'])
			// 	->name('forms.merge');


			Route::get('{form}/formrows/create', [FileCabinet::getController('formrow', 'create'), 'createFromForm'])
				->name('forms.formrows.create');
			Route::post('{form}/formrows', [FileCabinet::getController('formrow', 'store'), 'storeFromForm'])->name('formrows.storeFromForm');

			//FormIndexController
			Route::get('pdf-order', [FileCabinet::getController('form', 'pdfOrder'), 'index'])->name('forms.pdfOrder');
			Route::post('pdf-order', [FileCabinet::getController('form', 'pdfOrder'), 'storeMassReorder'])->name('forms.storePdfOrder');
			Route::get('{form}/formrows/pdf-order', [FileCabinet::getController('formrow', 'pdfOrder'), 'index'])->name('forms.formrows.pdfOrder');
			Route::post('{form}/formrows/pdf-order', [FileCabinet::getController('formrow', 'pdfOrder'), 'storeMassReorder'])->name('forms.formrows.storePdfOrder');

			Route::get('', [FileCabinet::getController('form', 'index'), 'index'])->name('forms.index');

			//FormCreateStoreController
			Route::get('create', [FileCabinet::getController('form', 'create'), 'create'])->name('forms.create');
			Route::post('', [FileCabinet::getController('form', 'store'), 'store'])->name('forms.store');

			Route::get('{form}', [FileCabinet::getController('form', 'show'), 'show'])->name('forms.show');
			Route::get('{form}/edit', [FileCabinet::getController('form', 'edit'), 'edit'])->name('forms.edit');
			Route::put('{form}', [FileCabinet::getController('form', 'edit'), 'update'])->name('forms.update');

			Route::delete('{form}/delete', [FileCabinet::getController('form', 'destroy'), 'destroy'])->name('forms.destroy');
		});

		Route::group([
			'prefix' => 'formrows',
			'middleware' => [$managerRoleMiddleware],
		], function()
		{
			Route::get('{formrow}/condense-index', [FileCabinet::getController('formrow', 'condenseIndex'), 'index'])->name('formrows.condenseIndex');
			Route::get('{formrow}/condense/{targetRow}', [FileCabinet::getController('formrow', 'condense'), 'condense'])->name('formrows.condense');

			Route::get('{formrow}/move-index', [FileCabinet::getController('formrow', 'moveIndex'), 'index'])->name('formrows.moveIndex');
			Route::get('{formrow}/move/{form}', [FileCabinet::getController('formrow', 'move'), 'move'])->name('forms.move');

			//FormrowReorderController
			Route::post('reorder', [FileCabinet::getController('formrow', 'reorder'), 'storeMassReorder'])->name('formrows.storeMassReorder');

			//FormrowIndexController
			Route::get('', [FileCabinet::getController('formrow', 'index'), 'index'])->name('formrows.index');

			Route::get('{formrow}', [FileCabinet::getController('formrow', 'show'), 'show'])->name('formrows.show');
			Route::get('{formrow}/edit', [FileCabinet::getController('formrow', 'edit'), 'edit'])->name('formrows.edit');
			Route::put('{formrow}', [FileCabinet::getController('formrow', 'edit'), 'update'])->name('formrows.update');

			Route::delete('{formrow}/delete', [FileCabinet::getController('formrow', 'destroy'), 'destroy'])->name('formrows.destroy');
		});

		Route::group([
			'middleware' => ['web', 'auth'],
			'prefix' => 'attach'
			],
			function()
			{
				//FormAttachByCategory
				Route::get('by-category/{category}/to-class/{class}/key/{key}', [FileCabinet::getController('form', 'attachByCategory'), 'attachByCategory'])->name('forms.attachByCategory')
				;
			});

	}
);
