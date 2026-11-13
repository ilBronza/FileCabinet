<colgroup>
    <col style="width: 28px">
    @foreach($populationColumns as $populationColumn)
        <col>
    @endforeach
    @foreach($populationControls as $populationControl)
        @if($populationControl !== 'number')
            <col style="width: 28px">
        @endif
    @endforeach
</colgroup>
