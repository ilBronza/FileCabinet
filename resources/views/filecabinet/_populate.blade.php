@include('filecabinet::dossiers.population._assets')
@php($categoryPanel = new \IlBronza\FileCabinet\Helpers\PopulationPanel('category:' . $filecabinet->getKey()))
<div class="uk-card uk-card-default uk-card-small" data-filecabinet-category="{{ $filecabinet->getKey() }}">
    <div class="uk-card-header">
        <div uk-grid>
            <span class="uk-h2 uk-width-1-1 uk-flex uk-flex-middle">
                @if(! $filecabinet->isRoot() && $filecabinet->canGeneratePartialPdf())
                    @php($partialPdfButton = $filecabinet->getGeneratePartialPdfButton())
                    <a href="{{ $partialPdfButton->getHref() }}"
                       class="filecabinet-menu-control filecabinet-menu-opener uk-margin-small-right"
                       uk-tooltip title="{{ $partialPdfButton->getText() }}"
                       aria-label="{{ $partialPdfButton->getText() }}">
                        <span aria-hidden="true">{!! \IlBronza\Buttons\Icons\FaIcon::inline('file-pdf') !!}</span>
                    </a>
                @endif
                <span class="uk-width-expand">{{ $filecabinet->getCategory()->getName() }}</span>
                <x-uikittemplate::collapse-toggle
                    :element="$categoryPanel"
                    :aria-label="__('filecabinet::population.toggleCategory', ['name' => $filecabinet->getCategory()->getName()])"
                    class="uk-flex-none uk-margin-small-left"
                />
            </span>
            
            {!! $filecabinet->getPopulationNavbar()->render() !!}
            @if($accessUrl = \IlBronza\FileCabinet\Helpers\AccessSettings::url($filecabinet))
                <a class="uk-button uk-button-default uk-button-small" href="{{ $accessUrl }}">{{ __('filecabinet::access.title') }}</a>
                <a class="uk-button uk-button-default uk-button-small" href="{{ \IlBronza\FileCabinet\Helpers\AccessSettings::url($filecabinet->getCategory()) }}">{{ __('filecabinet::access.category') }}</a>
            @endif
            @if(auth()->user()?->hasAnyRole(config('filecabinet.roles.manager', [])) && \IlBronza\FileCabinet\Helpers\PopulationAccess::canUpdate($filecabinet))
                <a class="uk-button uk-button-default uk-button-small" href="{{ $filecabinet->getEditUrl() }}">{{ __('filecabinet::population.settings') }}</a>
            @endif
        </div>

        @php($dossiers = \IlBronza\FileCabinet\Helpers\HierarchyAccess::visible($filecabinet->getDossiers()))
        <div class="{{ $categoryPanel->getCollapseTargetHtmlClassesString() }}">
            @if(count($dossiers) > 1)
            @include('filecabinet::dossiers.menu')
            @endif
        </div>

    </div>

    <div id="{{ $categoryPanel->getCollapseTargetId() }}" class="uk-card-body {{ $categoryPanel->getCollapseTargetHtmlClassesString() }}">
        @include('filecabinet::dossiers.populate')
    </div>


    @if($filecabinet->mustShowChildrenContent())
    <div class="uk-card-footer {{ $categoryPanel->getCollapseTargetHtmlClassesString() }}">
        <ul>
            @foreach(\IlBronza\FileCabinet\Helpers\HierarchyAccess::visible($filecabinet->getChildren())->sortBy('sorting_index') as $child)
            <li>
                @include('filecabinet::filecabinet._populate', [
                    'filecabinet' => $child,
                    'seeChildrenContent' => $filecabinet->mustShowChildrenContent()
                    ])
            </li>
            @endforeach
        </ul>
    </div>
    @endif

</div>
