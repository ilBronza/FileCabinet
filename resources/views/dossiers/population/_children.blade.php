@if(($children = $dossier->getChildren())->isNotEmpty())
    <div class="uk-margin-left uk-margin-top {{ (new \IlBronza\FileCabinet\Helpers\PopulationPanel('dossier:' . $dossier->getKey()))->getCollapseTargetHtmlClassesString() }}">
        @include('filecabinet::dossiers.populate', ['dossiers' => $children])
    </div>
@endif
