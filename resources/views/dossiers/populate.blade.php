@include('filecabinet::dossiers.population._assets')
<ul class="uk-list dossiers-populate">
    @foreach(\IlBronza\FileCabinet\Helpers\PopulationRenderer::groups($dossiers, $filecabinet ?? null, $viewMode) as $group)
    <li @if($group['layout'] !== 'table') id="dossier{{ $group['dossiers']->first()->getKey() }}" @endif>
        @if($group['layout'] === 'table')
            @include('filecabinet::dossiers.population._table', ['groupDossiers' => $group['dossiers']])
        @else
            @php($dossier = $group['dossiers']->first())
            @if($group['layout'] === 'cards')
                @include('filecabinet::dossiers._populate', ['childDossierIndex' => $dossier->getDisplaySortingIndex()])
            @else
                @include('filecabinet::dossiers.population._summary', ['populationLayout' => $group['layout']])
                @include('filecabinet::dossiers.population._children')
            @endif
        @endif
    </li>
    @endforeach
</ul>
