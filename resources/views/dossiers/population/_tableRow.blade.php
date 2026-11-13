@php
    $canPopulate = $viewMode === 'populate' && \IlBronza\FileCabinet\Helpers\PopulationAccess::canUpdate($dossier);
    $populationForm = $canPopulate ? $dossier->getIbForm() : null;
    $populationFields = $populationForm?->fields->keyBy(fn ($field) => $field->getName());
    $dossierRows = \IlBronza\FileCabinet\Helpers\PopulationRenderer::rows($dossier)->groupBy('formrow_id');
@endphp
<tr id="dossier{{ $dossier->getKey() }}">
    {{-- Keep each dossier's native form around its controls. A form cannot wrap
         a tr; the presentation table aligns its cells with the shared headings. --}}
    <td colspan="{{ $populationColumns->count() + count($populationControls) }}" class="uk-padding-remove">
        @if($canPopulate)
            @include('form::uikit._opening', ['form' => $populationForm])
            @include('filecabinet::dossiers.population._hiddenFields')
        @endif
        <table class="uk-table uk-table-small population-input-row" role="presentation">
            @include('filecabinet::dossiers.population._tableColumns')
            <tbody><tr>
                <td class="population-control-cell" data-population-control="number">{{ $dossier->getDisplaySortingIndex() }}</td>
                @foreach($populationColumns as $populationColumn)
                    <td>
                        @forelse($dossierRows->get($populationColumn->getKey(), collect()) as $dossierrow)
                            @include('filecabinet::dossiers.population._field')
                        @empty
                            <span class="uk-text-muted">—</span>
                        @endforelse
                    </td>
                @endforeach
                @foreach($populationControls as $populationControl)
                    @if($populationControl !== 'number')
                        <td class="population-control-cell" data-population-control="{{ $populationControl }}">
                            @include('filecabinet::dossiers.population._control')
                        </td>
                    @endif
                @endforeach
            </tr></tbody>
        </table>
        @if($canPopulate)
            @include('form::uikit._closure')
        @endif
    </td>
</tr>
