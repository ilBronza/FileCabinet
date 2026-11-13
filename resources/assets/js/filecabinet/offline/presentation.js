const jquery = require('jquery');
const UIkit = require('uikit');
UIkit.use(require('uikit/dist/js/uikit-icons'));
require('select2');
window.UIkit = UIkit;

function mount(presentation, root) {
    if (!presentation || presentation.version !== 1 || !presentation.html)
        throw new Error('Questa copia usa la vecchia interfaccia. Aggiorna il questionario quando sei online; le risposte locali restano conservate e si possono esportare.');
    document.querySelectorAll('[data-filecabinet-theme]').forEach(node => node.remove());
    for (const href of presentation.styles || []) {
        const link = document.createElement('link'); link.rel = 'stylesheet'; link.href = href;
        link.dataset.filecabinetTheme = 'true'; document.head.append(link);
    }
    for (const css of presentation.css || []) {
        const style = document.createElement('style'); style.textContent = css;
        style.dataset.filecabinetTheme = 'true'; document.head.append(style);
    }
    document.body.className = presentation.bodyClass || '';
    const template = document.createElement('template'); template.innerHTML = presentation.html;
    // The server strips scripts. Never run field upload/AJAX handlers from a stored page.
    template.content.querySelectorAll('script').forEach(script => script.remove());
    root.replaceChildren(template.content);
    root.querySelectorAll('[data-filecabinet-category]').forEach(category => {
        if (!category.id) category.id = 'filecabinet-category-' + category.dataset.filecabinetCategory;
    });
    root.querySelectorAll('a[href]').forEach(link => {
        const url = new URL(link.getAttribute('href'), location.href);
        const cabinet = url.pathname.match(/\/filecabinets\/([^/]+)\/populate$/)?.[1];
        const category = cabinet && [...root.querySelectorAll('[data-filecabinet-category]')].find(node => node.dataset.filecabinetCategory === cabinet);
        if (category) link.href = '#' + category.id;
        else if (url.protocol === 'http:' || url.protocol === 'https:') { link.target = '_blank'; link.rel = 'noopener'; }
        if (link.querySelector('.fa-plus,.fa-wrench,.fa-xmark') || /create|delete|destroy|update-fields|new-instance|javascript:/i.test(url.href) || link.classList.contains('fieldreplicatorbutton'))
            link.dataset.filecabinetOnlineOnly = 'true';
    });
    root.querySelectorAll('[data-population-archive]').forEach(button => button.dataset.filecabinetOnlineOnly = 'true');
    root.querySelectorAll('[data-filecabinet-online-only]').forEach(node => {
        node.setAttribute('aria-disabled', 'true'); node.title = 'Disponibile dalla versione online';
    });
}
function initialize(presentation) {
    UIkit.update();
    // Only scripts explicitly marked by the shared FileCabinet/UIkit components.
    for (const source of presentation.behaviors || []) {
        const script = document.createElement('script'); script.textContent = source;
        document.body.append(script); script.remove();
    }
    widgets(document.getElementById('questionnaire'));
}
function widgets(root) {
    jquery(root).find('select').each(function () {
        if (this.disabled || jquery(this).data('select2')) return;
        jquery(this).select2({ width: '100%', allowClear: !this.required, placeholder: this.dataset.placeholder || 'Seleziona…' });
    });
}
function replace(container, html) {
    const template = document.createElement('template'); template.innerHTML = html || '';
    template.content.querySelectorAll('script').forEach(script => script.remove());
    const field = template.content.querySelector('[data-filecabinet-row]');
    if (!field) throw new Error('Componente del campo non disponibile. Aggiorna il questionario.');
    jquery(container).find('select').each(function () { if (jquery(this).data('select2')) jquery(this).select2('destroy'); });
    container.replaceWith(field);
    return field;
}
module.exports = { mount, initialize, widgets, replace, jquery };
