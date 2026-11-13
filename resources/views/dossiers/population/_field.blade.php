@if($canPopulate)
    @php
        $populationField = clone $populationFields->get($dossierrow->getFormfieldName());
        $populationField->showLabel = false;
        $populationField->readOnly = $populationField->isReadOnly() || $dossierrow->isFormfieldReadOnly();
        if ($populationField->isReadOnly())
            $populationField->disabled = true;
        if ($populationField instanceof \IlBronza\FormField\Fields\BooleanFormField) {
            // Native form submissions must use Laravel's boolean values.
            $populationField->nullableValues = ['true' => '1', 'false' => '0', 'null' => ''];
            $populationField->compulsoryValues = ['true' => '1', 'false' => '0'];
        }
    @endphp
    <fieldset class="population-field uk-fieldset @if($dossierrow->isFileType()) population-file-field @endif" aria-label="{{ $dossierrow->getFormrow()->getName() }}" @if($populationField->isReadOnly()) disabled @endif>
        <label class="population-field-label uk-hidden-visually" for="{{ $populationField->getId() }}">{{ $dossierrow->getFormrow()->getName() }}</label>
        @if($populationField->isMultiple() && ! $populationField->isDisabled() && ! $populationField->isReadOnly() && ! $dossierrow->isFileType())
            {{-- A cleared multiple select must still be submitted. Selected
                 name[] values replace this scalar fallback in a native POST. --}}
            <input type="hidden" name="{{ $populationField->getName() }}" value="">
        @endif
        {!! $populationField->render() !!}
    </fieldset>
@else
    @include('filecabinet::dossiers.population._value')
@endif
