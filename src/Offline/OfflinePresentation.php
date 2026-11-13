<?php

namespace IlBronza\FileCabinet\Offline;

use DOMDocument;
use DOMElement;
use DOMXPath;
use IlBronza\FileCabinet\Helpers\DossierrowFormFieldHelper;
use IlBronza\FileCabinet\Http\Controllers\Filecabinets\FilecabinetPopulateController;
use IlBronza\FileCabinet\Models\Dossierrow;
use IlBronza\FileCabinet\Models\Filecabinet;

/** Stores the actual online components; the offline client never rebuilds their layout. */
class OfflinePresentation
{
    public function render(Filecabinet $cabinet, array $sections): array
    {
        // Theme body classes and project includes must see the population route,
        // not the JSON endpoint that transports this presentation.
        $currentRequest = app('request');
        $onlineRequest = \Illuminate\Http\Request::create($cabinet->getPopulateUrl(), 'GET');
        $onlineRequest->setUserResolver($currentRequest->getUserResolver());
        if ($currentRequest->hasSession()) $onlineRequest->setLaravelSession($currentRequest->session());
        $route = clone app('router')->getRoutes()->getByName($cabinet->getKeyedRouteName('populate'));
        $route->bind($onlineRequest);
        $onlineRequest->setRouteResolver(fn () => $route);
        \Illuminate\Support\Facades\Request::swap($onlineRequest);
        try {
            $controller = app(FilecabinetPopulateController::class);
            $controller->setModel($cabinet);
            $controller->setRootFilecabinet();
            $html = view('filecabinet::filecabinet.populate', [
                'filecabinet' => $cabinet, 'navbar' => $controller->buildNavbar(), 'viewMode' => 'populate',
            ])->render();
        } finally { \Illuminate\Support\Facades\Request::swap($currentRequest); }
        $document = $this->document($html);
        $xpath = new DOMXPath($document);
        $styles = [];
        foreach ($xpath->query('//head/link[@rel="stylesheet"]') as $link) {
            $href = $link->getAttribute('href');
            if ($url = app(OfflineAssets::class)->versionedLocalAsset($href))
                $styles[] = $url;
            elseif (parse_url($href, PHP_URL_SCHEME) === 'https' && parse_url($href, PHP_URL_HOST) !== parse_url(url('/'), PHP_URL_HOST))
                $styles[] = $href;
        }
        // Inline styles are emitted by the same native components (tables, navigation, theme).
        $css = [];
        foreach ($xpath->query('//head/style') as $style)
            $css[] = $style->textContent;
        $body = $document->getElementsByTagName('body')->item(0);
        $fields = [];
        foreach ($sections as $section)
            foreach ($section['fields'] as $field)
                $fields[$field['id']] = $field;
        $this->prepare($document, $fields);
        $behaviors = [];
        foreach ($xpath->query('//script[@data-filecabinet-component or @data-ilbronza-component="collapse-toggle"]') as $script)
            $behaviors[] = $script->textContent;
        foreach (iterator_to_array($xpath->query('//script')) as $script)
            $script->parentNode->removeChild($script);
        return [
            'version' => 1, 'html' => implode('', array_map(fn ($node) => $document->saveHTML($node), iterator_to_array($body->childNodes))),
            'bodyClass' => $body->getAttribute('class'), 'styles' => array_values(array_unique($styles)),
            'css' => $css, 'behaviors' => $behaviors,
            'assets' => app(OfflineAssets::class)->dependencies($styles),
            'schemas' => array_map(fn ($field) => $field['schema'], $fields),
        ];
    }

    public function field(Dossierrow $row): string
    {
        // FileFormField builds presentation metadata on its model. Never dirty the
        // row that a synchronization/upload transaction may subsequently persist.
        $renderRow = clone $row;
        $renderRow->setRelation('formrow', clone $row->getFormrow());
        $field = DossierrowFormFieldHelper::createFieldFromDossierrow($renderRow);
        if ($row->isFileType()) {
            $form = new \IlBronza\Form\Form;
            $form->setModel($row->getDossier());
            $form->setAction('#');
            $form->setMethod('PUT');
            $field->setForm($form);
        }
        $field->showLabel = true;
        $document = $this->document('<!doctype html><html><body>'.$field->render().'</body></html>');
        $this->prepare($document, [(string) $row->getKey() => ['id' => (string) $row->getKey()]]);
        foreach (iterator_to_array($document->getElementsByTagName('script')) as $script)
            $script->parentNode->removeChild($script);
        $body = $document->getElementsByTagName('body')->item(0);
        return implode('', array_map(fn ($node) => $document->saveHTML($node), iterator_to_array($body->childNodes)));
    }

    private function document(string $html): DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try { $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        return $document;
    }

    private function prepare(DOMDocument $document, array $fields): void
    {
        $xpath = new DOMXPath($document);
        foreach (iterator_to_array($xpath->query('//input[@name="_token" or @name="_method"] | //meta[@name="csrf-token"]')) as $node)
            $node->parentNode->removeChild($node);
        // Keep small public images (e.g. the user's avatar) with the private
        // owner-scoped HTML, rather than putting them in the shared asset cache.
        foreach ($xpath->query('//img[@src]') as $image) {
            $asset = app(OfflineAssets::class)->versionedLocalAsset($image->getAttribute('src'));
            if (!$asset) continue;
            $path = public_path(parse_url($asset, PHP_URL_PATH));
            if (filesize($path) > 256 * 1024) continue;
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            if (!str_starts_with($mime, 'image/')) continue;
            $image->setAttribute('src', 'data:'.$mime.';base64,'.base64_encode(file_get_contents($path)));
            $image->removeAttribute('srcset');
        }
        foreach ($xpath->query('//*') as $node) {
            foreach (iterator_to_array($node->attributes) as $attribute)
                if (str_starts_with(strtolower($attribute->name), 'on') || $attribute->name === 'data-csrf-token')
                    $node->removeAttribute($attribute->name);
        }
        foreach ($xpath->query('//*[@class]') as $container)
            foreach (explode(' ', $container->getAttribute('class')) as $class)
                if (str_starts_with($class, 'filecabinet-dossierrow-')) {
                    $id = substr($class, strlen('filecabinet-dossierrow-'));
                    if (isset($fields[$id])) $container->setAttribute('data-filecabinet-row', $id);
                }
        foreach ($xpath->query('//input[@name] | //select[@name] | //textarea[@name]') as $input) {
            $id = preg_replace('/\[\]$/', '', $input->getAttribute('name'));
            if (! isset($fields[$id])) continue;
            $container = $input;
            while ($container->parentNode instanceof DOMElement) {
                if (str_contains(' '.$container->getAttribute('class').' ', ' fieldcontainer ')) break;
                $container = $container->parentNode;
            }
            $container->setAttribute('data-filecabinet-row', $id);
        }
        foreach ($xpath->query('//form') as $form) {
            $form->setAttribute('action', '#');
            $form->setAttribute('novalidate', 'novalidate');
            $form->setAttribute('data-filecabinet-local-form', '');
        }
    }
}
