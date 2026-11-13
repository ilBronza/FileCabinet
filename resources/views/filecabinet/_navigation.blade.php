@php
    $navigationButtons = $navbar->getButtons();
    $navigationStateKey = 'filecabinet-navigation:v1:' . hash('sha256', json_encode([
        (string) auth()->id(),
        $navigationButtons->first()?->getHref(),
    ]));
@endphp
<nav id="filecabinet-sections" class="filecabinet-navigation" data-filecabinet-navigation
     data-state-key="{{ $navigationStateKey }}" aria-label="{{ __('filecabinet::messages.filecabinetSections') }}"
     data-expand-section="{{ __('filecabinet::messages.expandSection') }}"
     data-collapse-section="{{ __('filecabinet::messages.collapseSection') }}"
     data-expand-branch="{{ __('filecabinet::messages.expandSectionsBranch') }}"
     data-collapse-branch="{{ __('filecabinet::messages.collapseSectionsBranch') }}">
    <ul class="uk-nav uk-nav-default">
        @foreach($navigationButtons as $button)
            @include('filecabinet::filecabinet._navigationItem', ['path' => (string) $loop->index])
        @endforeach
    </ul>
</nav>
