@extends('uikittemplate::app')

@php
    $collapsibleMenu = $filecabinet->usesCollapsibleMenu();
    $canPopulateOffline = ($viewMode ?? 'populate') === 'populate' && config('filecabinet.offline.enabled', true);
@endphp

@section('layout.offcanvas')
@if($collapsibleMenu)
<div id="filecabinet-navigation" uk-offcanvas="overlay: true">
    <div class="uk-offcanvas-bar uk-width-large">
        <button class="uk-offcanvas-close filecabinet-menu-control" type="button" aria-label="{{ __('filecabinet::messages.closeSectionsMenu') }}"><span aria-hidden="true">{!! \IlBronza\Buttons\Icons\FaIcon::inline('xmark') !!}</span></button>
        <h2 class="uk-h3">{{ __('filecabinet::messages.filecabinetSections') }}</h2>
        @include('filecabinet::filecabinet._navigation')
    </div>
</div>
@endif
@endsection

@section('content')

@if($targetModel = $filecabinet->getFilecabinetable())
    <h1 class="uk-h1">
        <a href="{{ $targetModel->getEditUrl() }}">
            <i uk-icon="file-edit"></i>
        </a>
        {{ $targetModel->getFilecabinetModelName() }}
    </h1>
@endif

<div class="uk-flex uk-flex-middle uk-flex-wrap uk-margin-bottom">
    @if($collapsibleMenu)
    <button class="filecabinet-menu-control filecabinet-menu-opener uk-margin-small-right" type="button"
            uk-toggle="target: #filecabinet-navigation"
            aria-controls="filecabinet-navigation"
            aria-label="{{ __('filecabinet::messages.openSectionsMenu') }}"
            title="{{ __('filecabinet::messages.openSectionsMenu') }}"><span aria-hidden="true">{!! \IlBronza\Buttons\Icons\FaIcon::inline('bars') !!}</span></button>
    @endif
    <div class="uk-margin-small-right">
        {!! $filecabinet->getGenerateTotalPdfButton()->render() !!}
    </div>
    @if($canPopulateOffline)
        <a class="uk-button uk-button-default" href="{{ route(config('filecabinet.routePrefix') . 'offline.entry', ['filecabinet' => $filecabinet->getKey()]) }}">Compila offline</a>
    @endif
</div>

@if($collapsibleMenu)
    @include('filecabinet::filecabinet._populate', ['level' => 1])
@else
    <div uk-grid>
        <div class="uk-width-large filecabinet-sidebar">
            <div class="filecabinet-sidebar-sticky">
                @include('filecabinet::filecabinet._navigation')
            </div>
        </div>
        <div class="uk-width-expand">
            @include('filecabinet::filecabinet._populate', ['level' => 1])
        </div>
    </div>
@endif

@include('filecabinet::filecabinet._navigationAssets')

@endsection
