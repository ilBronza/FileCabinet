<!doctype html>
<html lang="{{ App::getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Compilazione offline · FileCabinet</title>
    @foreach($assets['styles'] as $style)
        <link rel="stylesheet" href="{{ $style }}">
    @endforeach
    @foreach($assets['scripts'] as $script)
        <script defer src="{{ $script }}"></script>
    @endforeach
</head>
<body data-filecabinet-offline>
    <aside class="filecabinet-offline-toolbar uk-section uk-section-muted uk-padding-small" aria-label="Compilazione offline">
        <div class="uk-flex uk-flex-middle uk-flex-wrap uk-grid-small" uk-grid>
            <div class="uk-width-expand"><strong id="title">FileCabinet</strong><p id="summary" class="uk-text-meta uk-margin-remove">Apertura della copia locale…</p></div>
            <div class="uk-flex uk-flex-wrap uk-grid-small" uk-grid>
                <span><button id="sync" class="uk-button uk-button-primary uk-button-small" disabled>Sincronizza ora</button></span>
                <span><button id="refresh" class="uk-button uk-button-default uk-button-small" disabled>Aggiorna questionario</button></span>
                <span><button id="export" class="uk-button uk-button-default uk-button-small" disabled>Esporta copia</button></span>
                <span><a id="online" class="uk-button uk-button-text uk-button-small" hidden>Apri versione online</a></span>
            </div>
        </div>
        <div class="uk-text-meta uk-margin-small-top"><span id="status" role="status" aria-live="polite">Apertura…</span> · <span id="offline-ready"></span></div>
        <p id="notice" class="uk-alert-warning uk-padding-small" role="alert" hidden></p>
    </aside>
    <div id="questionnaire"></div>
    <div id="offline-recovery" class="uk-padding-small" hidden></div>
    <noscript>Per compilare il questionario occorre attivare JavaScript.</noscript>
</body>
</html>
