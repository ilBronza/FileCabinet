@php
    $populationRows = \IlBronza\FileCabinet\Helpers\PopulationRenderer::rows($dossier);
    $canPopulate = $viewMode === 'populate' && \IlBronza\FileCabinet\Helpers\PopulationAccess::canUpdate($dossier);
    $populationForm = $canPopulate ? $dossier->getIbForm() : null;
    $populationFields = $populationForm?->fields->keyBy(fn ($field) => $field->getName());
@endphp
@php($dossierPanel = new \IlBronza\FileCabinet\Helpers\PopulationPanel('dossier:' . $dossier->getKey()))
<section class="uk-card uk-card-default uk-card-small" data-population-layout="{{ $populationLayout }}">
    <div class="uk-card-header uk-background-muted">
        <div class="uk-flex uk-flex-middle">
            <div class="uk-width-expand uk-flex uk-flex-middle uk-flex-between uk-flex-wrap">
                <h3 class="uk-card-title uk-margin-remove">{{ $dossier->getName() }}</h3>
                @include('filecabinet::dossiers.population._actions')
            </div>
            <x-uikittemplate::collapse-toggle
                :element="$dossierPanel"
                :aria-label="__('filecabinet::population.toggleForm', ['name' => $dossier->getName()])"
                class="uk-flex-none uk-margin-small-left"
            />
        </div>
    </div>
    <div id="{{ $dossierPanel->getCollapseTargetId() }}" class="uk-card-body {{ $dossierPanel->getCollapseTargetHtmlClassesString() }}">
        @if($canPopulate)
            @include('form::uikit._opening', ['form' => $populationForm])
            @include('filecabinet::dossiers.population._hiddenFields')
        @endif
        @if($populationRows->isEmpty())
            <p class="uk-text-muted">{{ __('filecabinet::population.empty') }}</p>
        @elseif($populationLayout === 'table_vertical')
            <div class="uk-overflow-auto">
                <table class="uk-table uk-table-small uk-table-striped uk-table-divider">
                    <caption class="uk-hidden-visually">{{ $dossier->getName() }}</caption>
                    <thead><tr><th scope="col">{{ __('filecabinet::population.field') }}</th><th scope="col">{{ __('filecabinet::population.value') }}</th></tr></thead>
                    <tbody>
                    @foreach($populationRows as $dossierrow)
                        <tr><th scope="row">{{ $dossierrow->getFormrow()->getName() }}</th><td>@include('filecabinet::dossiers.population._field')</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="uk-grid-small" uk-grid>
                @foreach($populationRows as $dossierrow)
                    <dl class="uk-margin-remove @if($populationLayout === 'dl_horizontal') uk-width-1-1 uk-grid-small @else uk-width-1-1 uk-width-1-2@m @endif"
                        @if($populationLayout === 'dl_horizontal') uk-grid @endif>
                        <dt class="@if($populationLayout === 'dl_horizontal') uk-width-1-1 uk-width-1-3@s @endif">{{ $dossierrow->getFormrow()->getName() }}</dt>
                        <dd class="uk-margin-remove @if($populationLayout === 'dl_horizontal') uk-width-1-1 uk-width-2-3@s @endif">@include('filecabinet::dossiers.population._field')</dd>
                    </dl>
                @endforeach
            </div>
        @endif
        @if($canPopulate)
            <div class="uk-margin-top uk-flex uk-flex-middle uk-grid-small" uk-grid>
                @foreach(['save', 'cancel'] as $populationControl)
                    <span>@include('filecabinet::dossiers.population._control')</span>
                @endforeach
            </div>
            @include('form::uikit._closure')
        @endif
    </div>
</section>
