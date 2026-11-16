<?php

namespace IlBronza\FileCabinet\Helpers;

use IlBronza\Category\Models\Category;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Models\Form;
use IlBronza\FileCabinet\Models\Formrow;

class AccessSettings
{
    public static function models(): array
    {
        return [
            'filecabinet' => Filecabinet::getProjectClassName(),
            'category' => config('category.models.category.class', Category::class),
            'form' => Form::getProjectClassName(),
            'formrow' => Formrow::getProjectClassName(),
        ];
    }
}
