<?php

namespace IlBronza\FileCabinet\Models\Traits;

trait PopulationLayoutTrait
{
    public function setPopulationLayoutAttribute(?string $layout): void
    {
        $this->attributes['population_layout'] = $layout === '' ? null : $layout;
    }
}
