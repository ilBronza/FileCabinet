<?php

namespace IlBronza\FileCabinet\Tests\Feature;

use IlBronza\FileCabinet\FileCabinet as FileCabinetPackage;
use IlBronza\FileCabinet\Http\Controllers\Filecabinets\FilecabinetPdfController;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Models\Form;
use IlBronza\FileCabinet\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;

if (! class_exists(\App\Http\Controllers\Controller::class)) {
    require_once __DIR__ . '/../Fixtures/AppController.php';
}

class PartialPdfOwner extends Model
{
    protected $table = 'partial_pdf_owners';

    public function getPdfFilename(): string { return 'report.pdf'; }
    public function userCanSee(): bool { return (bool) $this->getAttribute('visible'); }
}

class FilecabinetPartialPdfTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('filecabinet', require __DIR__ . '/../../config/filecabinet.php');
        $app['config']->set('category.models.category', [
            'class' => \IlBronza\Category\Models\Category::class,
            'table' => 'partial_pdf_categories',
        ]);
        $app->singleton('filecabinet', fn () => new FileCabinetPackage());
    }

    protected function defineRoutes($router): void
    {
        require __DIR__ . '/../../routes/filecabinet.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->app['view']->addNamespace('filecabinet', __DIR__ . '/../../resources/views');

        Schema::create('partial_pdf_owners', function (Blueprint $table) {
            $table->id();
            $table->boolean('visible');
        });
        DB::table('partial_pdf_owners')->insert(['id' => 1, 'visible' => true]);

        Schema::create('partial_pdf_categories', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('pdf_title')->nullable();
            $table->softDeletes();
        });
        Schema::create(config('filecabinet.models.filecabinet.table'), function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('parent_id')->nullable();
            $table->string('category_id');
            $table->string('filecabinet_template_id')->nullable();
            $table->nullableMorphs('filecabinetable');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create(config('filecabinet.models.dossier.table'), function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('form_id');
            $table->string('parent_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create(config('filecabinet.models.dossierFilecabinet.table'), function (Blueprint $table) {
            $table->string('dossier_id');
            $table->string('filecabinet_id');
            $table->softDeletes();
        });
        Schema::table((new Form())->getTable(), function (Blueprint $table) {
            $table->unsignedInteger('sorting_index')->nullable();
            $table->unsignedInteger('pdf_sorting_index')->nullable();
            $table->boolean('pdf_show')->nullable();
        });

        foreach (['root' => null, 'section' => 'root', 'subsection' => 'section', 'sibling' => 'root'] as $id => $parent) {
            DB::table('partial_pdf_categories')->insert(['id' => $id, 'name' => $id]);
            DB::table(config('filecabinet.models.filecabinet.table'))->insert([
                'id' => $id, 'parent_id' => $parent, 'category_id' => $id,
                'filecabinetable_type' => PartialPdfOwner::class, 'filecabinetable_id' => 1,
            ]);
            $this->addForm($id, $id);
        }
        $this->addForm('hidden', 'section', ['pdf_show' => false]);
        $this->addForm('first', 'section', ['pdf_sorting_index' => 0]);
    }

    private function addForm(string $id, string $cabinet, array $attributes = []): void
    {
        DB::table((new Form())->getTable())->insert($attributes + [
            'id' => $id, 'name' => 'form-' . $id, 'sorting_index' => 10,
        ]);
        DB::table(config('filecabinet.models.dossier.table'))->insert(['id' => $id, 'form_id' => $id]);
        DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert([
            'dossier_id' => $id, 'filecabinet_id' => $cabinet,
        ]);
    }

    private function expectPdf(string $filename, array $branches): FilecabinetPdfController
    {
        $controller = Mockery::mock(FilecabinetPdfController::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $controller->setModelClass();
        $controller->shouldReceive('renderPdf')->once()->with($filename)->andReturnUsing(function () use ($controller, $branches) {
            $tree = $controller->getRootFilecabinet();
            $this->assertSame($branches[0], $tree->getKey());
            $this->assertSame($tree, $controller->getModel());
            $this->assertTrue($tree->pdfRendering);
            $flatten = function ($node) use (&$flatten) {
                return collect([$node->getKey()])->concat($node->getChildren()->flatMap($flatten));
            };
            $this->assertEqualsCanonicalizing($branches, $flatten($tree)->all());

            return response(view('filecabinet::pdf.filecabinet._filecabinet', ['filecabinet' => $tree])->render());
        });
        $this->app->instance(FilecabinetPdfController::class, $controller);

        return $controller;
    }

    public static function sections(): iterable
    {
        yield 'category with descendants' => ['section', ['section', 'subsection'], ['first', 'section', 'subsection'], ['root', 'sibling', 'hidden']];
        yield 'leaf category' => ['subsection', ['subsection'], ['subsection'], ['root', 'section', 'sibling', 'hidden', 'first']];
    }

    #[DataProvider('sections')]
    public function test_partial_pdf_contains_only_the_selected_category_and_its_descendants(string $section, array $branches, array $included, array $excluded): void
    {
        $controller = $this->expectPdf('report-' . $section . '.pdf', $branches);
        $this->assertContains('generatePartialPdf', $controller->allowedMethods);
        $response = $this->get(Filecabinet::findOrFail($section)->getGeneratePartialPdfUrl())->assertOk();
        $response->assertSeeInOrder(array_map(fn ($id) => 'form-' . $id, $included));
        foreach ($excluded as $id) {
            $response->assertDontSee('form-' . $id);
        }
    }

    public function test_total_pdf_still_exports_the_entire_cabinet_from_a_subsection(): void
    {
        $this->expectPdf('report.pdf', ['root', 'section', 'subsection', 'sibling']);
        $this->get(Filecabinet::findOrFail('subsection')->getGenerateTotalPdfUrl())->assertOk()
            ->assertSee('form-root')->assertSee('form-section')->assertSee('form-subsection')
            ->assertSee('form-sibling')->assertDontSee('form-hidden');
    }

    public function test_partial_pdf_keeps_owner_access_checks(): void
    {
        DB::table('partial_pdf_owners')->update(['visible' => false]);
        $this->get(Filecabinet::findOrFail('section')->getGeneratePartialPdfUrl())->assertForbidden();
    }

    public function test_section_filename_can_use_the_root_owner(): void
    {
        $section = Filecabinet::findOrFail('section')->setRelation('filecabinetable', null);
        $this->assertSame('report-section.pdf', (new FilecabinetPdfController())->getPartialPdfFilename($section));
    }
}
