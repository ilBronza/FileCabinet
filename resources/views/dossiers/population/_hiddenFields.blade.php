@foreach($populationForm->fields->filter(fn ($field) => $field->getName() === '_population_version') as $populationHiddenField)
    {!! $populationHiddenField->render() !!}
@endforeach
