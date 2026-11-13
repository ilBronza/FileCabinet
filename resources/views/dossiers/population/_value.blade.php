@if($dossierrow->isFileType())
    @if($dossierrow->getFilePath())
        <a href="{{ $dossierrow->getDownloadFileUrl() }}">{{ __('filecabinet::population.download') }}</a>
    @else
        <span class="uk-text-muted">—</span>
    @endif
@else
    @php($value = $dossierrow->renderFormfieldValue())
    @if($dossierrow->getRowType() instanceof \IlBronza\FileCabinet\Providers\RowTypes\BaseModelReferenceRow || $dossierrow->getRowType() instanceof \IlBronza\FileCabinet\Providers\RowTypes\UnavailableRow)
        {!! $value !!}
    @else
        {!! $value === null || $value === '' ? '<span class="uk-text-muted">—</span>' : nl2br(e($value)) !!}
    @endif
@endif
