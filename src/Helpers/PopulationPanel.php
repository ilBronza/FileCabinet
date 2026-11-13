<?php

namespace IlBronza\FileCabinet\Helpers;

use IlBronza\UikitTemplate\Traits\CollapsibleElementTrait;

class PopulationPanel
{
    use CollapsibleElementTrait;

    public function __construct(string $key)
    {
        $this->setCollapsible()
            ->setCollapseTargetId('filecabinet-panel-' . sha1($key))
            ->setCollapseStateKey('filecabinet:' . $key);
    }
}
