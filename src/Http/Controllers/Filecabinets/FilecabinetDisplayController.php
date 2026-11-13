<?php

namespace IlBronza\FileCabinet\Http\Controllers\Filecabinets;

use IlBronza\FileCabinet\Helpers\FilecabinetGetTreeHelper;
use IlBronza\FileCabinet\Helpers\FilecabinetTemplateSyncHelper;
use IlBronza\FileCabinet\Http\Controllers\Filecabinets\FilecabinetCRUD;
use IlBronza\FileCabinet\Models\Filecabinet;
use Illuminate\Http\Request;

class FilecabinetDisplayController extends FilecabinetCRUD
{
    public function setRootFilecabinet() : Filecabinet
    {
        $this->rootFilecabinet = FilecabinetGetTreeHelper::getDescendantTreeWithForms($this->getModel());

        return $this->getRootFilecabinet();
    }

    public function getViewMode() : string
    {
        return $this->viewMode;
    }

    public function getRootFilecabinet() : Filecabinet
    {
        return $this->rootFilecabinet;        
    }

    public function buildNavbar()
    {
        return app('menu')->createFromRecursiveTree(
            'filecabinets',
            $this->getRootFilecabinet(),
            $this->getModel()
        );
    }

    public function display(Filecabinet|string $filecabinet)
    {
        if(is_string($filecabinet))
            $filecabinet = $this->findModel($filecabinet);

        $this->setModel($filecabinet);

        if ($this->viewMode === 'populate' && \IlBronza\FileCabinet\Helpers\PopulationAccess::canUpdate($this->getModel()))
            FilecabinetTemplateSyncHelper::sync($this->getModel());
        elseif ($this->viewMode === 'populate')
            $this->viewMode = 'show';

        $filecabinet = $this->getModel()->fresh();
        if (! $filecabinet || $filecabinet->trashed()) {
            $root = $this->getModel()->getRoot();
            return redirect()->to($root->getPopulateUrl());
        }
        $this->setModel($filecabinet);

        $this->setRootFilecabinet();

        $navbar = $this->buildNavbar();
        $viewMode = $this->getViewMode();

        return view('filecabinet::filecabinet.populate', compact(
            'filecabinet',
            'navbar',
            'viewMode'
        ));
    }
}
