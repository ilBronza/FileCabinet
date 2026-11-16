<?php

namespace IlBronza\FileCabinet\Http\Controllers\Access;

use IlBronza\AccountManager\Authorization\ModelAccess;
use IlBronza\CRUD\Helpers\ModelManagers\CrudModelEditor;
use IlBronza\FileCabinet\Helpers\AccessSettings;
use IlBronza\FileCabinet\Helpers\HierarchyAccess;
use IlBronza\FileCabinet\Http\Controllers\CRUDFileCabinetPackageController;
use IlBronza\FileCabinet\Models\Form;
use IlBronza\FileCabinet\Providers\FieldsetsParameters\ModelAccessFieldsetsParameters;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ModelAccessController extends CRUDFileCabinetPackageController
{
    public $allowedMethods = [
        'edit',
        'update',
    ];

    public function setModelClass()
    {
        $this->modelClass = Form::getProjectClassName();
    }

    protected function resource(string $type, string $key): Model
    {
        $class = AccessSettings::models()[$type] ?? null;
        abort_unless($class, 404);
        $model = $class::query()->findOrFail($key);
        abort_unless(AccessSettings::canManage($model), 403);
        $this->modelClass = $class;
        $this->setModel($model);

        return $model;
    }

    public function edit(string $type, string $key)
    {
        $model = $this->resource($type, $key);
        foreach (HierarchyAccess::ACTIONS as $action) {
            $roles = app(ModelAccess::class)->roles($model, $action);
            $model->setAttribute('access_' . $action . '_mode', $roles === null ? 'inherit' : ($roles === [] ? 'deny' : 'roles'));
            $model->setAttribute('access_' . $action . '_roles', $roles ?? []);
        }
        $helper = CrudModelEditor::buildForm($model, new ModelAccessFieldsetsParameters, route(config('filecabinet.routePrefix') . 'access.update', [
            'type' => $type,
            'key' => $key,
        ]), [
            'updateEditor' => false,
        ]);
        $helper->setController($this);
        $helper->getForm()->setTitle(__('filecabinet::access.title') . ': ' . $model->getName());
        $helper->getForm()->setIntro(__('filecabinet::access.help'));

        return $helper->render();
    }

    public function update(Request $request, string $type, string $key)
    {
        $model = $this->resource($type, $key);
        $rules = [];
        foreach (HierarchyAccess::ACTIONS as $action) {
            $rules['access_' . $action . '_mode'] = [
                'required',
                'in:inherit,roles,deny',
            ];
            $rules['access_' . $action . '_roles'] = [
                'nullable',
                'array',
            ];
            $rules['access_' . $action . '_roles.*'] = [
                'required',
                'integer',
                'distinct',
            ];
        }
        $input = $request->validate($rules);
        $actions = [];
        foreach (HierarchyAccess::ACTIONS as $action) {
            $mode = $input['access_' . $action . '_mode'];
            $roles = $input['access_' . $action . '_roles'] ?? [];
            if ($mode === 'roles' && $roles === [])
                throw ValidationException::withMessages([
                    'access_' . $action . '_roles' => __('filecabinet::access.choose_roles'),
                ]);
            $actions[$action] = match ($mode) {
                'inherit' => null,
                'deny' => [],
                'roles' => $roles,
            };
        }
        app(ModelAccess::class)->replaceMany($model, $actions);

        return redirect()->route(config('filecabinet.routePrefix') . 'access.edit', [
            'type' => $type,
            'key' => $key,
        ])->with('success', __('filecabinet::access.saved'));
    }
}
