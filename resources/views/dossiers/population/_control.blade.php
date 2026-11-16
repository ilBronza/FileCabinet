@if($canPopulate)
    @if($populationControl === 'create' && $dossier->isRepeatable())
        @php($controlLabel = __('filecabinet::population.createInstance', ['name' => $dossier->getName()]))
        <a class="population-control" href="{{ $dossier->getCreateNewInstanceUrl() }}"
           uk-tooltip title="{{ $controlLabel }}" aria-label="{{ $controlLabel }}">
            <i class="fa-solid fa-plus" aria-hidden="true"></i>
        </a>
    @elseif($populationControl === 'archive' && \IlBronza\FileCabinet\Helpers\PopulationAccess::canDelete($dossier))
        @php($controlLabel = __('filecabinet::population.archiveInstance', ['name' => $dossier->getName(), 'number' => $dossier->getDisplaySortingIndex()]))
        <button class="population-control" type="button" data-population-archive
                data-archive-url="{{ $dossier->getDeleteUrl() }}"
                data-archive-confirm="{{ __('filecabinet::population.archiveConfirm', ['name' => $dossier->getName(), 'number' => $dossier->getDisplaySortingIndex()]) }}"
                data-csrf-token="{{ csrf_token() }}"
                uk-tooltip title="{{ $controlLabel }}" aria-label="{{ $controlLabel }}">
            <i class="fa-solid fa-box-archive" aria-hidden="true"></i>
        </button>
    @elseif($populationControl === 'update' && $dossier->mustBeUpdated())
        @php($controlLabel = __('filecabinet::population.updateFields', ['name' => $dossier->getName()]))
        <a class="population-control" href="{{ $dossier->getUpdateFieldsUrl() }}"
           uk-tooltip title="{{ $controlLabel }}" aria-label="{{ $controlLabel }}">
            <i class="fa-solid fa-wrench" aria-hidden="true"></i>
        </a>
    @elseif($populationControl === 'save' && isset($populationForm) && $populationForm->hasSubmitButton())
        <button class="population-control" type="submit" name="save" value="1"
                uk-tooltip title="{{ $populationForm->getSubmitButtonText() }}" aria-label="{{ $populationForm->getSubmitButtonText() }}">
            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
        </button>
    @elseif($populationControl === 'cancel' && isset($populationForm) && $populationForm->hasCancelButton())
        @php($controlLabel = __('filecabinet::population.controls.cancel'))
        <a class="population-control" href="{{ $populationForm->getCancelUrl() }}"
           uk-tooltip title="{{ $controlLabel }}" aria-label="{{ $controlLabel }}">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </a>
    @endif
@endif
