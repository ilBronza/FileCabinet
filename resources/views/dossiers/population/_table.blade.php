@php($tablePanel = new \IlBronza\FileCabinet\Helpers\PopulationPanel('form:' . $filecabinet->getKey() . ':' . $groupDossiers->first()->getForm()->getKey() . ':' . $groupDossiers->first()->getKey()))
@php($populationColumns = \IlBronza\FileCabinet\Helpers\PopulationRenderer::columns($groupDossiers))
@php($populationControls = \IlBronza\FileCabinet\Helpers\PopulationRenderer::controls($groupDossiers, $viewMode))
@php($creationDossier = $viewMode === 'populate' ? $groupDossiers->first(fn ($item) => $item->isRepeatable() && \IlBronza\FileCabinet\Helpers\PopulationAccess::canUpdate($item)) : null)
<section class="uk-card uk-card-default uk-card-small population-table" data-population-layout="table">
    <div class="uk-card-header uk-flex uk-flex-middle">
        <div class="uk-width-expand uk-flex uk-flex-middle uk-flex-wrap">
            <h3 class="uk-card-title uk-margin-remove">{{ $groupDossiers->first()->getName() }}</h3>
            @if($creationDossier)
                <span class="uk-margin-small-left" data-population-create>
                    @include('filecabinet::dossiers.population._control', ['dossier' => $creationDossier, 'canPopulate' => true, 'populationControl' => 'create'])
                </span>
            @endif
        </div>
        <x-uikittemplate::collapse-toggle
            :element="$tablePanel"
            :aria-label="__('filecabinet::population.toggleForm', ['name' => $groupDossiers->first()->getName()])"
            class="uk-flex-none uk-margin-small-left"
        />
    </div>
    <div id="{{ $tablePanel->getCollapseTargetId() }}" class="uk-card-body uk-overflow-auto {{ $tablePanel->getCollapseTargetHtmlClassesString() }}">
        <table class="uk-table uk-table-small uk-table-divider population-input-table" style="min-width: {{ $populationColumns->count() * 220 + count($populationControls) * 28 }}px; @if($populationColumns->isEmpty()) width: auto; @endif">
            <caption class="uk-hidden-visually">{{ $groupDossiers->first()->getName() }}</caption>
            @include('filecabinet::dossiers.population._tableColumns')
            <thead><tr>
                <th scope="col" class="population-control-cell" data-population-control="number">{{ __('filecabinet::population.controls.number') }}</th>
                @foreach($populationColumns as $populationColumn)
                    <th scope="col">{{ $populationColumn->getName() }}</th>
                @endforeach
                @foreach($populationControls as $populationControl)
                    @if($populationControl !== 'number')
                        <th scope="col" class="population-control-cell" data-population-control="{{ $populationControl }}"
                            uk-tooltip title="{{ __('filecabinet::population.controls.' . $populationControl) }}"
                            aria-label="{{ __('filecabinet::population.controls.' . $populationControl) }}">
                            <i class="fa-solid fa-{{ ['archive' => 'box-archive', 'update' => 'wrench', 'save' => 'floppy-disk', 'cancel' => 'xmark'][$populationControl] }}" aria-hidden="true"></i>
                        </th>
                    @endif
                @endforeach
            </tr></thead>
            <tbody>
                @foreach($groupDossiers as $dossier)
                    @include('filecabinet::dossiers.population._tableRow')
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@foreach($groupDossiers as $dossier)
    @if($dossier->getChildren()->isNotEmpty())
        <div class="uk-margin-top {{ $tablePanel->getCollapseTargetHtmlClassesString() }}">
            <h4>{{ $dossier->getDisplaySortingIndex() }} {{ $dossier->getName() }}</h4>
            @include('filecabinet::dossiers.population._children')
        </div>
    @endif
@endforeach
