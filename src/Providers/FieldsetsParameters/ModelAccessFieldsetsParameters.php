<?php

namespace IlBronza\FileCabinet\Providers\FieldsetsParameters;

use IlBronza\AccountManager\Models\Role;
use IlBronza\FileCabinet\Helpers\HierarchyAccess;
use IlBronza\Form\Helpers\FieldsetsProvider\FieldsetParametersFile;

class ModelAccessFieldsetsParameters extends FieldsetParametersFile
{
    public function _getFieldsetsParameters(): array
    {
        $roleClass = config('permission.models.role', Role::class);
        $roles = $roleClass::query()->orderBy('name')->pluck('name', 'id')->all();
        $fieldsets = [];
        foreach (HierarchyAccess::ACTIONS as $action) {
            $fieldsets[$action] = [
                'translationPrefix' => 'filecabinet::access',
                'legend' => __('filecabinet::access.' . $action),
                'fields' => [
                    'access_' . $action . '_mode' => [
                        'type' => 'select',
                        'updateEditor' => false,
                        'label' => __('filecabinet::access.' . $action),
                        'multiple' => false,
                        'list' => [
                            'inherit' => __('filecabinet::access.inherit'),
                            'roles' => __('filecabinet::access.selected_roles'),
                            'deny' => __('filecabinet::access.deny'),
                        ],
                        'rules' => 'required|in:inherit,roles,deny',
                    ],
                    'access_' . $action . '_roles' => [
                        'type' => 'select',
                        'updateEditor' => false,
                        'label' => __('filecabinet::access.roles'),
                        'multiple' => true,
                        'list' => $roles,
                        'rules' => 'nullable|array',
                    ],
                ],
                'width' => [
                    '1-3@m',
                ],
            ];
        }

        return $fieldsets;
    }
}
