<?php

namespace IlBronza\FileCabinet\Providers\FormFields;

use IlBronza\FormField\Fields\RadioFormField;

class FilecabinetMenuFormField extends RadioFormField
{
    public function getRenderType(): string
    {
        return 'radio';
    }

    public function getFormOldSelected(): array
    {
        // The generic radio field treats false and zero as an empty selection.
        return [match ($value = $this->getFormOldValue()) {
            null, '' => '',
            false, 0, '0' => 0,
            true, 1, '1' => 1,
            default => $value,
        }];
    }

    public function transformValueBeforeStore($value)
    {
        return $value === '' ? null : $value;
    }
}
