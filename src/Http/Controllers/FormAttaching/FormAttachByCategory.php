<?php

namespace IlBronza\FileCabinet\Http\Controllers\FormAttaching;

use App\Http\Controllers\Controller;
use IlBronza\Category\Models\Category;
use IlBronza\FileCabinet\Helpers\AttachByCategoryTreeHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class FormAttachByCategory extends Controller
{
	public function attachingDisambiguator(Model $model, Category $category)
	{
		$filecabinets = $model->getRootsFilecabinetByMainCategory($category);

		return view('filecabinet::filecabinet.attachingDisambiguator', compact('model', 'category', 'filecabinets'));
	}

	public function attachByCategory(Request $request, string $category, string $class, string $key)
	{
		$model = $class::findOrFail($key);
		$category = Category::getProjectClassName()::findOrFail($category);
        abort_if(method_exists($model, 'userCanSee') && ! $model->userCanSee(), 403);
        abort_if(method_exists($model, 'userCanUpdate') && ! $model->userCanUpdate(), 403);
        if (\Illuminate\Support\Facades\Gate::getPolicyFor($model))
            \Illuminate\Support\Facades\Gate::authorize('update', $model);
        \IlBronza\FileCabinet\Helpers\HierarchyAccess::authorize($category, 'write');

		if (($model->hasRootsFilecabinetByMainCategory($category)) && (! $request->input('force', false)))
			return $this->attachingDisambiguator($model, $category);

		$helper = AttachByCategoryTreeHelper::attachByCategory(
			$model, $category
		);

		return redirect()->to(
			$helper->getFilecabinet()->getPopulateUrl()
		);
	}
}
