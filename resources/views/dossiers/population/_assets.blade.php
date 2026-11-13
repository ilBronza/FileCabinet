@once
<style>
    .population-input-table, .population-input-row { table-layout: fixed; width: 100%; }
    .population-input-row, .population-input-table form { margin: 0; }
    .population-input-row td { vertical-align: top; overflow-wrap: anywhere; }
    .population-field { position: relative; min-width: 0; }
    .population-input-table > caption,
    .population-input-row .population-field-label {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        clip-path: inset(50%);
        white-space: nowrap;
        border: 0;
    }
    .population-input-row .fieldcontainer > .uk-form-label { display: none; }
    .population-input-row .fieldcontainer { margin-bottom: 0 !important; }
    .population-input-row .uk-form-controls { margin-left: 0 !important; }
    .population-input-row .population-file-field .dropzone {
        box-sizing: border-box;
        width: 120px;
        max-width: 100%;
        min-height: 30px;
        height: auto;
        padding: 4px 6px;
        margin: 0;
    }
    .population-input-row .population-file-field .dropzone .dz-message {
        display: block;
        margin: 0;
        font-size: 0;
        line-height: 1;
    }
    .population-input-row .population-file-field .dz-message > span,
    .population-input-row .population-file-field .dz-message .dz-button { font-size: 0; }
    .population-input-row .population-file-field .dz-message i { display: none; }
    .population-input-row .population-file-field .dz-message::after {
        content: @json(__('filecabinet::population.uploadFile'));
        font-size: 12px;
        line-height: 20px;
    }
    .population-input-row .population-file-field .dropzone .dz-preview { min-height: 0; margin: 0; }
    .population-input-row .population-file-field .dropzone .dz-preview .dz-image { width: 28px; height: 28px; }
    .population-input-row .population-file-field .dropzone .dz-preview.dz-success { display: none; }
    .population-input-row .population-file-field .fileslist { margin: 2px 0 0; padding: 0; list-style: none; }
    .population-input-row .fieldreplicatorbutton {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        padding: 0;
        margin: 2px 0 0 !important;
        min-height: 0;
        border: 0;
        border-radius: 0;
        background: none;
        box-shadow: none;
        color: inherit;
        font-size: 11px;
        line-height: 16px;
        text-transform: none;
    }
    .population-input-row .fieldreplicatorbutton i,
    .population-input-row .fieldreplicatorbutton svg { font-size: 10px; width: 10px; height: 10px; }
    .population-input-table .population-control-cell {
        text-align: center;
        vertical-align: middle;
        padding: 4px 3px;
        white-space: nowrap;
    }
    .population-control {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: none;
        appearance: none;
        background: none;
        border: 0;
        border-radius: 0;
        box-shadow: none;
        padding: 0;
        margin: 0;
        min-width: 0;
        min-height: 0;
        width: auto;
        height: auto;
        color: inherit;
        font: inherit;
        line-height: 1;
        text-decoration: none;
        cursor: pointer;
    }
    .population-control:hover { color: inherit; opacity: .7; text-decoration: none; }
    .population-control:focus-visible { outline: 1px solid currentColor; outline-offset: 3px; }
    .filecabinet-dossier-card > .uk-card-header > [uk-grid] > .ib-collapsible-toggle {
        order: 1;
        margin-left: auto;
        flex: none;
    }
    .filecabinet-dossier-card:has(> .uk-card-body.uk-hidden) > .uk-card-footer,
    .filecabinet-dossier-card:has(> .uk-card-body.uk-hidden) > .uk-card-header > .uk-margin-top {
        display: none;
    }
</style>
<script data-filecabinet-component>
    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-population-archive]');
        if (!button || button.disabled) return;
        event.preventDefault();
        if (!window.confirm(button.dataset.archiveConfirm)) return;

        // Use a separate native form: archiving must not validate or submit the
        // editable fields of this dossier or any other row.
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = button.dataset.archiveUrl;
        form.hidden = true;
        for (const [name, value] of Object.entries({_method: 'DELETE', _token: button.dataset.csrfToken})) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        }
        button.disabled = true;
        document.body.appendChild(form);
        form.submit();
    });

    document.addEventListener('toggled', (event) => {
        const target = event.target;
        if (!target.id?.startsWith('filecabinet-panel-')) return;

        const button = document.getElementById(target.id + '-toggle');
        button?.setAttribute('aria-expanded', String(!target.classList.contains('uk-hidden')));
    });
</script>
@endonce
