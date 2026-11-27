<?php

namespace IlBronza\FileCabinet\Http\Controllers\Filecabinets;

use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;
use IlBronza\FileCabinet\Helpers\FilecabinetPdfCompletionHelper;
use IlBronza\FileCabinet\Helpers\FilecabinetPdfTreeHelper;
use IlBronza\Ukn\Ukn;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Models\FilecabinetTemplate;
use Illuminate\Support\Str;

class FilecabinetPdfController extends FilecabinetDisplayController
{
    public $allowedMethods = [
        'generateTotalPdf',
        'generatePartialPdf',
    ];

    public function getView() : string
    {
        return 'filecabinet::pdf.filecabinet.total';
    }

    public function getHeaderFooterView() : string
    {
        return 'filecabinet::pdf.filecabinet._headerFooter';
    }

    public function getPdfLogo() : ?string
    {
        $logo = config('filecabinet.pdf.logo') ?? config('uikittemplate.logo');

        if (! $logo || preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $logo) || is_file($logo))
            return $logo;

        // Site logos use web paths, while Dompdf needs an absolute local file.
        $path = parse_url($logo, PHP_URL_PATH);

        if (! is_string($path) || $path === '')
            return $logo;

        $publicLogo = public_path(ltrim($path, '/'));

        return is_file($publicLogo) ? $publicLogo : $logo;
    }

    public function getPdfTitle() : ?string
    {
        $filecabinet = $this->getModel();

        return $filecabinet->getFilecabinetTemplate()?->getPdfTitle() ?? $filecabinet->getPdfTitle();
    }

    public function getPdfLogoMaxWidth() : ?int
    {
        return config('filecabinet.pdf.logo_max_width', 200);
    }

    public function getPdfLogoMaxHeight() : ?int
    {
        return config('filecabinet.pdf.logo_max_height');
    }

    public function getPdfHeaderMeasurementView() : string
    {
        return 'filecabinet::pdf.filecabinet._measureHeader';
    }

    public function getPdfHeaderHeight(array $headerFooterData) : float
    {
        // Measure with the same layout, fonts and page width as the final PDF.
        // Fixed elements do not reserve space in Dompdf's document flow.
        $dompdf = new Dompdf(config('dompdf.options', []));
        $dompdf->getOptions()->setIsRemoteEnabled(true);
        $dompdf->setBasePath(public_path());
        $dompdf->setPaper('a4', 'portrait');

        $height = 0;
        $dompdf->setCallbacks([[
            'event' => 'end_frame',
            'f' => function ($frame) use (&$height) {
                $node = $frame->get_node();

                if ($node instanceof \DOMElement && in_array('filecabinet-pdf-header', explode(' ', $node->getAttribute('class'))))
                    $height = max($height, $frame->get_margin_height());
            },
        ]]);

        $dompdf->loadHtml(view($this->getPdfHeaderMeasurementView(), [
            'headerFooterView' => $this->getHeaderFooterView(),
            'headerFooterData' => $headerFooterData,
        ])->render());
        $dompdf->render();

        // Convert points to CSS pixels, leaving 20px above and below the header.
        return max(90, ceil($height * $dompdf->getOptions()->getDpi() / 72) + 40);
    }

    public function getHeaderFooterData() : array
    {
        return [
            'logo' => $this->getPdfLogo(),
            'title' => $this->getPdfTitle(),
            'logoMaxWidth' => $this->getPdfLogoMaxWidth(),
            'logoMaxHeight' => $this->getPdfLogoMaxHeight(),
        ];
    }

    public function getPdfViewData($navbar = null) : array
    {
        $headerFooterData = $this->getHeaderFooterData();

        return [
            'filecabinet' => $this->getModel(),
            'navbar' => $navbar,
            'headerFooterView' => $this->getHeaderFooterView(),
            'headerFooterData' => $headerFooterData,
            'headerHeight' => $this->getPdfHeaderHeight($headerFooterData),
        ];
    }

    public function assignPdfModel()
    {
        $this->setModel($this->setRootFilecabinet());
        FilecabinetPdfTreeHelper::prepare($this->getModel());
    }

    public function getPdfFilename(Filecabinet $filecabinet)
    {
        $owner = $filecabinet->getFilecabinetable() ?? $filecabinet->getRoot()?->getFilecabinetable();

        return $owner->getPdfFilename();
    }

    public function getPartialPdfFilename(Filecabinet $filecabinet): string
    {
        $filename = pathinfo($this->getPdfFilename($filecabinet), PATHINFO_FILENAME);
        $section = Str::slug($filecabinet->getName()) ?: $filecabinet->getKey();

        return $filename . '-' . $section . '.pdf';
    }

    public function generateTotalPdf(string $filecabinet)
    {
        $filecabinet = $this->findModel($filecabinet);

        $this->setModel($filecabinet);

        $this->assignPdfModel();

        if ($response = $this->blockIfRequiredFieldsMissing())
            return $response;

        return $this->renderPdf($this->getPdfFilename($filecabinet));
    }

    public function generatePartialPdf(string $filecabinet)
    {
        $filecabinet = $this->findModel($filecabinet);

        $this->rootFilecabinet = $filecabinet::getChildTreeWithRelatedElements($filecabinet->getKey(), ['dossiers']);
        $this->setModel($this->getRootFilecabinet());
        FilecabinetPdfTreeHelper::prepare($this->getModel());

        if ($response = $this->blockIfRequiredFieldsMissing())
            return $response;

        return $this->renderPdf($this->getPartialPdfFilename($filecabinet));
    }

    /** Campi obbligatori mancanti da segnalare col banner nel PDF (modalita 'warning'). */
    protected ?string $missingRequiredFieldsWarning = null;

    public function getPdfTemplate() : ?FilecabinetTemplate
    {
        $filecabinet = $this->getModel();

        return $filecabinet->getFilecabinetTemplate() ?? $filecabinet->getRoot()?->getFilecabinetTemplate();
    }

    public function getPdfRequiredFieldsMissingMode() : ?string
    {
        if ($template = $this->getPdfTemplate())
            return $template->getPdfRequiredFieldsMissingMode();

        $mode = config('filecabinet.pdf.required_fields_missing');

        return in_array($mode, ['warning', 'error'], true) ? $mode : null;
    }

    /**
     * Campi obbligatori vuoti nei moduli stampati (impostazione del template, poi config):
     *  - null:      nessun controllo
     *  - 'warning': il PDF esce uguale, con sopra un banner "incompleto"
     *  - 'error':   il PDF non si genera, si torna indietro con l'elenco dei campi
     */
    protected function blockIfRequiredFieldsMissing()
    {
        if (! $mode = $this->getPdfRequiredFieldsMissingMode())
            return null;

        $missing = FilecabinetPdfCompletionHelper::missingRequiredRows($this->getModel());

        if ($missing->isEmpty())
            return null;

        $fields = FilecabinetPdfCompletionHelper::describe($missing);

        if ($mode === 'warning')
        {
            $this->missingRequiredFieldsWarning = $fields;

            return null;
        }

        // le notifiche UIkit interpretano l'HTML: i nomi dei campi vanno escapati
        Ukn::e(e(__('filecabinet::messages.pdfCannotBeCreated') . ' ' . __('filecabinet::messages.pdfRequiredFieldsMissing', ['fields' => $fields])));

        $previous = url()->previous();

        return redirect()->to(($previous && $previous !== url()->current()) ? $previous : $this->getModel()->getPopulateUrl());
    }

    protected function renderPdf(string $filename)
    {
        $template = $this->getPdfTemplate();

        if ($template?->mustPrintMenu())
            $navbar = $this->buildNavbar()->setViewFolder('pdf');

        $view = $this->getView();

        $pdf = Pdf::loadView($view, $this->getPdfViewData($navbar ?? null));

        $pdf->set_option('isRemoteEnabled', true);

        $pdf->setPaper('a4', 'portrait');

        if ($this->missingRequiredFieldsWarning)
            $this->addIncompleteBanner($pdf);

        return $pdf->stream($filename);
    }

    /** PNG trasparente del banner "incompleto"; filecabinet.pdf.incomplete_banner_image la sostituisce. */
    public function getIncompleteBannerImage() : string
    {
        return config('filecabinet.pdf.incomplete_banner_image')
            ?? realpath(__DIR__ . '/../../../../resources/assets/images/pdf-incomplete-banner.png');
    }

    /**
     * Banner "incompleto" (immagine) disegnato sul canvas dopo il rendering: sta sopra al
     * contenuto di ogni pagina e non tocca il layout (il PDF resta identico, solo con il banner).
     */
    protected function addIncompleteBanner($pdf) : void
    {
        $image = $this->getIncompleteBannerImage();

        if (! is_file($image) || ! ($size = getimagesize($image)))
            return;

        $pdf->render();

        $pdf->getDomPDF()->getCanvas()->page_script(function ($pageNumber, $pageCount, $canvas) use ($image, $size) {
            // centrata, larga l'85% della pagina, proporzioni dell'immagine
            $width = $canvas->get_width() * 0.85;
            $height = $width * $size[1] / $size[0];

            $canvas->image($image, ($canvas->get_width() - $width) / 2, ($canvas->get_height() - $height) / 2, $width, $height);
        });
    }
}
