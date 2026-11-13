@php
    $children = $button->getChildren()->filter(fn ($child) => \IlBronza\CRUD\Helpers\UserRolesPermissionsHelpers\UserRolesPermissionsHelper::hasValidItemRoles($child));
    $hasChildren = $children->isNotEmpty();
    $expanded = $button->isActive() || $button->containsActiveElement();
    $branchId = 'filecabinet-branch-' . $path;
    $branchKey = hash('sha256', (string) $button->getHref());
    $sectionName = trim(strip_tags($button->getText()));
    $sectionLabel = __($expanded ? 'filecabinet::messages.collapseSection' : 'filecabinet::messages.expandSection', ['section' => $sectionName]);
    $branchLabel = __('filecabinet::messages.expandSectionsBranch', ['section' => $sectionName]);
    $button->setRenderingContext('filecabinet-navigation-');
@endphp

<li class="@if($expanded) uk-active uk-open @endif @if($hasChildren) uk-parent @endif"
    @if($hasChildren) data-filecabinet-branch="{{ $branchKey }}" data-section="{{ $sectionName }}" @endif>
    <div class="filecabinet-navigation-row">
        @include('buttons::uikit._a', ['parentIconAttribute' => 'hidden'])
        @if($hasChildren)
            <span class="filecabinet-menu-actions">
                <button class="filecabinet-menu-control" type="button" data-filecabinet-toggle="section"
                        aria-controls="{{ $branchId }}" aria-expanded="{{ $expanded ? 'true' : 'false' }}"
                        aria-label="{{ $sectionLabel }}" title="{{ $sectionLabel }}">
                    <span data-filecabinet-icon="collapsed" aria-hidden="true" @if($expanded) hidden @endif>{!! \IlBronza\Buttons\Icons\FaIcon::inline('chevron-right') !!}</span>
                    <span data-filecabinet-icon="expanded" aria-hidden="true" @if(! $expanded) hidden @endif>{!! \IlBronza\Buttons\Icons\FaIcon::inline('chevron-down') !!}</span>
                </button>
                <button class="filecabinet-menu-control" type="button" data-filecabinet-toggle="branch"
                        aria-controls="{{ $branchId }}" aria-pressed="false"
                        aria-label="{{ $branchLabel }}" title="{{ $branchLabel }}">
                    <span data-filecabinet-icon="collapsed" aria-hidden="true">{!! \IlBronza\Buttons\Icons\FaIcon::inline('angles-down') !!}</span>
                    <span data-filecabinet-icon="expanded" aria-hidden="true" hidden>{!! \IlBronza\Buttons\Icons\FaIcon::inline('angles-up') !!}</span>
                </button>
            </span>
        @endif
    </div>
    @if($hasChildren)
        <ul id="{{ $branchId }}" class="uk-nav-sub" @if(! $expanded) hidden @endif>
            @foreach($children as $child)
                @include('filecabinet::filecabinet._navigationItem', ['button' => $child, 'path' => $path . '-' . $loop->index])
            @endforeach
        </ul>
    @endif
</li>
