@php($canPopulate = $viewMode === 'populate' && \IlBronza\FileCabinet\Helpers\PopulationAccess::canUpdate($dossier))
<div class="uk-flex uk-flex-middle uk-flex-wrap uk-grid-small" uk-grid>
    <span>{{ $dossier->getDisplaySortingIndex() }}</span>
    @foreach(['create', 'update'] as $populationControl)
        <span>@include('filecabinet::dossiers.population._control')</span>
    @endforeach
</div>
