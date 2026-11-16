<?php

namespace IlBronza\FileCabinet\Tests\Feature;

use DOMDocument;
use DOMXPath;
use IlBronza\FileCabinet\FileCabinet as FileCabinetService;
use IlBronza\FileCabinet\Helpers\PopulationLayout;
use IlBronza\FileCabinet\Helpers\PopulationRenderer;
use IlBronza\FileCabinet\Models\Dossier;
use IlBronza\FileCabinet\Models\Dossierrow;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Models\Form;
use IlBronza\FileCabinet\Models\Formrow;
use IlBronza\FileCabinet\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

class PopulationLayoutTest extends TestCase
{
    private string $viewsDirectory;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('filecabinet', require __DIR__ . '/../../config/filecabinet.php');
        $app['config']->set('app.template', \IlBronza\UikitTemplate\UikitTemplate::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['session']->regenerateToken();
        $this->app->instance('filecabinet', new FileCabinetService());
        $this->app->instance('uikittemplate', new \IlBronza\UikitTemplate\UikitTemplate());
        $this->app->register(\IlBronza\Buttons\ButtonsServiceProvider::class);
        $this->app->register(\IlBronza\Menu\MenuServiceProvider::class);
        $this->viewsDirectory = sys_get_temp_dir() . '/population-layout-' . uniqid();
        mkdir($this->viewsDirectory, 0777, true);
        config()->set('view.compiled', $this->viewsDirectory);
        $this->app['view']->addNamespace('filecabinet', __DIR__ . '/../../resources/views');
        $this->app['view']->addNamespace('uikittemplate', dirname((new \ReflectionClass(\IlBronza\UikitTemplate\UikitTemplate::class))->getFileName(), 2) . '/resources/views');
        foreach (['form' => \IlBronza\Form\Form::class, 'formfield' => \IlBronza\FormField\FormField::class] as $namespace => $class) {
            $root = dirname((new \ReflectionClass($class))->getFileName(), 2);
            $this->app['view']->addNamespace($namespace, $root . '/resources/views');
            $this->app['translator']->addNamespace($namespace, $root . '/resources/lang');
            if (file_exists($root . '/config/' . $namespace . '.php'))
                config()->set($namespace, require $root . '/config/' . $namespace . '.php');
        }
        $this->app['translator']->addNamespace('filecabinet', __DIR__ . '/../../resources/lang');
        $this->app['router']->put('dossiers/{dossier}/update', fn () => '')
            ->name((new Dossier())->getKeyedRouteName('update'));
        $this->app['router']->delete('dossiers/{dossier}/delete', fn () => '')
            ->name((new Dossier())->getKeyedRouteName('destroy'));
        foreach (['populate', 'show', 'createNewInstance', 'updateFields'] as $action)
            $this->app['router']->get('dossiers/{dossier}/' . $action, fn () => '')
                ->name((new Dossier())->getKeyedRouteName($action));
        $this->app['router']->get('dossierrows/{dossierrow}/download', fn () => '')
            ->name((new Dossierrow())->getKeyedRouteName('downloadFile'));
    }

    protected function tearDown(): void
    {
        if (isset($this->viewsDirectory))
            (new Filesystem())->deleteDirectory($this->viewsDirectory);
        parent::tearDown();
    }

    private function migration(): \Illuminate\Database\Migrations\Migration
    {
        return require __DIR__ . '/../../database/migrations/2026_11_12_000004_add_population_layout_to_forms_and_filecabinets.php';
    }

    public function test_nullable_overrides_persist_and_reset_and_migration_rolls_back_without_losing_records(): void
    {
        Schema::table(config('filecabinet.models.form.table'), fn (Blueprint $table) => $table->string('slug')->nullable());
        Schema::create(config('filecabinet.models.filecabinet.table'), function (Blueprint $table) {
            $table->string('id')->primary();
            $table->timestamps();
            $table->softDeletes();
        });
        DB::table(config('filecabinet.models.filecabinet.table'))->insert(['id' => 'cabinet']);
        DB::table(config('filecabinet.models.form.table'))->insert(['id' => 'form', 'name' => 'Existing']);
        $this->migration()->up();
        $form = Form::findOrFail('form');
        $cabinet = Filecabinet::findOrFail('cabinet');
        $this->assertNull($form->population_layout);
        $this->assertNull($cabinet->population_layout);
        $this->assertSame('cards', $form->getPopulationLayout($cabinet));
        config()->set('filecabinet.population.layout', 'table');
        $this->assertSame('table', $form->getPopulationLayout($cabinet));
        $cabinet->population_layout = 'dl';
        $cabinet->save();
        $form->population_layout = 'cards';
        $form->save();
        $this->assertSame('dl', $cabinet->fresh()->getPopulationLayout());
        $this->assertSame('cards', $form->fresh()->getPopulationLayout($cabinet->fresh()));
        $form->population_layout = '';
        $form->save();
        $this->assertNull($form->fresh()->population_layout);
        $this->assertSame('dl', $form->fresh()->getPopulationLayout($cabinet->fresh()));
        $cabinet->population_layout = null;
        $cabinet->save();
        $this->assertSame('table', $form->fresh()->getPopulationLayout($cabinet->fresh()));
        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn($form->getTable(), 'population_layout'));
        $this->assertFalse(Schema::hasColumn($cabinet->getTable(), 'population_layout'));
        $this->assertSame('Existing', Form::findOrFail('form')->getName());
        $this->assertNotNull(Filecabinet::find('cabinet'));
    }

    public function test_invalid_or_absent_config_falls_back_and_selects_validate_every_layout(): void
    {
        $form = new Form();
        $cabinet = new Filecabinet();
        foreach ([null, 'invalid', ['table']] as $invalid) {
            config()->set('filecabinet.population.layout', $invalid);
            $this->assertSame('cards', $form->getPopulationLayout($cabinet));
        }
        config()->set('filecabinet.population.layout', 'table');
        $form->population_layout = 'invalid';
        $cabinet->population_layout = 'dl_horizontal';
        $this->assertSame('dl_horizontal', $form->getPopulationLayout($cabinet));
        $parameters = PopulationLayout::fieldParameters();
        foreach (array_merge([null, ''], PopulationLayout::LAYOUTS) as $layout)
            $this->assertTrue(validator(['layout' => $layout], ['layout' => $parameters['rules']])->passes());
        $this->assertFalse(validator(['layout' => 'invalid'], ['layout' => $parameters['rules']])->passes());
    }

    private function form(string $id = 'form', ?string $layout = null): Form
    {
        $form = new Form();
        $form->forceFill(['id' => $id, 'name' => 'Form ' . $id, 'population_layout' => $layout]);
        $fields = collect();
        foreach (['text', 'boolean', 'hidden', 'missing'] as $index => $type) {
            $field = new Formrow();
            $field->forceFill([
                'id' => $id . '-' . $type, 'name' => 'Label ' . $type, 'slug' => $type,
                'type' => $type === 'boolean' ? 'boolean' : 'text',
                'table_show' => $type !== 'hidden', 'sorting_index' => $index,
            ]);
            $fields->push($field);
        }
        $form->setRelation('formrows', $fields);
        return $form;
    }

    private function dossier(Form $form, string $id, int $sorting = 0, bool $writable = false): Dossier
    {
        $dossier = new PopulationLayoutDossier();
        $dossier->forceFill(['id' => $id, 'form_id' => $form->getKey(), 'sorting_index' => $sorting]);
        $dossier->setRelation('form', $form);
        $dossier->setRelation('formrows', $form->getFormrows());
        $dossier->setRelation('children', collect());
        $owner = new class extends Model {
            public bool $writable = false;
            public function userCanUpdate(): bool { return $this->writable; }
        };
        $owner->writable = $writable;
        $dossier->setRelation('dossierable', $owner);
        $rows = collect();
        foreach ($form->getFormrows()->reject(fn ($field) => $field->slug === 'missing') as $field) {
            $row = new Dossierrow();
            $row->forceFill(['id' => $id . '-' . $field->slug, 'formrow_id' => $field->getKey(), 'string' => $id . ' ' . $field->slug, 'boolean' => false]);
            $row->setRelation('formrow', $field);
            $row->setRelation('dossier', $dossier);
            $rows->push($row);
        }
        $dossier->setRelation('dossierrows', $rows);
        return $dossier;
    }

    private function html(array $dossiers, Filecabinet $cabinet, string $mode = 'populate'): string
    {
        return view('filecabinet::dossiers.populate', [
            'dossiers' => collect($dossiers), 'filecabinet' => $cabinet, 'viewMode' => $mode,
        ])->render();
    }

    public function test_cards_keep_global_order_while_tables_group_only_the_supplied_instances(): void
    {
        $cabinet = new Filecabinet();
        $formA = $this->form('a');
        $formB = $this->form('b', 'cards');
        $dossiers = collect([$this->dossier($formA, 'a2', 3), $this->dossier($formB, 'b1', 2), $this->dossier($formA, 'a1', 1)]);
        $groups = PopulationRenderer::groups($dossiers, $cabinet, 'populate');
        $this->assertSame(['a1', 'b1', 'a2'], $groups->map(fn ($group) => $group['dossiers']->first()->getKey())->all());
        $cabinet->population_layout = 'table';
        $groups = PopulationRenderer::groups($dossiers, $cabinet, 'populate');
        $this->assertSame(['table', 'cards'], $groups->pluck('layout')->all());
        $this->assertSame(['a1', 'a2'], $groups[0]['dossiers']->pluck('id')->all());
        $this->assertSame([1, 2], $groups[0]['dossiers']->map->getDisplaySortingIndex()->all());
        $this->assertSame(['cards', 'cards', 'cards'], PopulationRenderer::groups($dossiers, $cabinet, 'edit')->pluck('layout')->all());
        $this->assertSame(['cards', 'cards', 'cards'], PopulationRenderer::groups($dossiers, null, 'populate')->pluck('layout')->all());
    }

    public function test_plain_table_contains_all_fields_repeated_values_and_no_read_side_effects(): void
    {
        $cabinet = new Filecabinet();
        $cabinet->id = 'cabinet';
        $form = $this->form();
        $dossier = $this->dossier($form, 'first');
        $repeat = clone $dossier->dossierrows->first();
        $repeat->id = 'repeat';
        $repeat->string = 'second value';
        $dossier->dossierrows->push($repeat);
        DB::enableQueryLog();
        $cabinet->population_layout = 'table';
        $html = $this->html([$dossier], $cabinet, 'show');
        $this->assertStringContainsString('id="dossierfirst"', $html);
        $this->assertStringContainsString('first text', $html);
        $this->assertStringContainsString('second value', $html);
        $this->assertStringContainsString('No', $html);
        $this->assertStringContainsString('Label hidden', $html);
        $this->assertCount(3, PopulationRenderer::columns(collect([$dossier])));
        // Authorization may read its pivot, but rendering must not create/read missing answers.
        $this->assertSame([], array_values(array_filter(DB::getQueryLog(),
            fn ($query) => ! str_starts_with($query['query'], 'select exists(select * from "accountmanager_model_role_actions")'))));
        $this->assertStringNotContainsString('wannabedatatable', $html);
        $this->assertStringNotContainsString('dataset =', $html);
        $this->assertStringNotContainsString('<input', $html);
    }

    public static function summaryLayouts(): iterable
    {
        foreach (['table_vertical', 'dl', 'dl_horizontal'] as $layout)
            foreach (['populate', 'show'] as $mode)
                yield "$layout $mode" => [$layout, $mode];
    }

    #[DataProvider('summaryLayouts')]
    public function test_summary_layouts_render_values_children_and_correct_actions(string $layout, string $mode): void
    {
        $cabinet = new Filecabinet();
        $cabinet->forceFill(['id' => 'cabinet', 'population_layout' => $layout]);
        $dossier = $this->dossier($this->form(), 'parent', 0, true);
        $dossier->dossierrows->first()->string = '<script>alert(1)</script>';
        $child = $this->dossier($this->form('child', 'cards'), 'child');
        $dossier->setRelation('children', collect([$child]));
        $html = $this->html([$dossier], $cabinet, $mode);
        $document = new DOMDocument();
        @$document->loadHTML($html);
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query('//section[@data-population-layout="' . $layout . '"]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="dossierchild"]')->length);
        $this->assertSame(0, $xpath->query('//script[contains(text(), "alert(1)")]')->length);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        if ($mode === 'show')
            $this->assertStringContainsString('No', $html);
        $this->assertSame($mode === 'populate' ? 1 : 0, $xpath->query('//form[@action]')->length);
        $this->assertGreaterThan(0, substr_count($html, 'Label hidden'));
        $this->assertSame($layout === 'table_vertical' ? 1 : 0, $xpath->query('//table')->length);
        $this->assertSame($layout === 'table_vertical' ? 0 : 3, $xpath->query('//dl')->length);
    }

    public function test_complete_table_view_uses_plain_tables_and_preserves_nested_cards(): void
    {
        $cabinet = new Filecabinet();
        $cabinet->forceFill(['id' => 'cabinet', 'population_layout' => 'table']);
        $form = $this->form();
        $a = $this->dossier($form, 'a');
        $b = $this->dossier($form, 'b', 1);
        $a->setRelation('children', collect([$this->dossier($this->form('child', 'cards'), 'child')]));
        $html = $this->html([$a, $b], $cabinet, 'show');
        $this->assertSame(1, substr_count($html, 'data-population-layout="table"'));
        $this->assertStringNotContainsString('wannabedatatable', $html);
        $this->assertStringContainsString('population-input-table', $html);
        $this->assertStringContainsString('dossierchild', $html);
        $this->assertStringContainsString('dossiera', $html);
        $this->assertStringContainsString('dossierb', $html);
        $this->assertStringContainsString('Label hidden', $html);
    }

    public static function editableLayouts(): iterable
    {
        foreach (['table', 'table_vertical', 'dl', 'dl_horizontal'] as $layout)
            yield $layout => [$layout];
    }

    #[DataProvider('editableLayouts')]
    public function test_inputs_belong_to_the_correct_dossier_form_and_keep_tokens_and_versions(string $layout): void
    {
        $cabinet = new Filecabinet();
        $cabinet->forceFill(['id' => 'cabinet', 'population_layout' => $layout]);
        $form = $this->form();
        $a = $this->dossier($form, 'a', 0, true);
        $b = $this->dossier($form, 'b', 1, true);
        $a->population_version_for_test = 'version-a';
        $b->population_version_for_test = 'version-b';
        $html = $this->html([$a, $b], $cabinet);
        $document = new DOMDocument();
        @$document->loadHTML($html);
        $xpath = new DOMXPath($document);
        $this->assertSame(2, $xpath->query('//form')->length);
        $this->assertSame(0, $xpath->query('//form//form')->length);
        foreach (['a', 'b'] as $id) {
            $forms = $xpath->query('//form[contains(@action, "/dossiers/' . $id . '/update")]');
            $this->assertSame(1, $forms->length);
            $node = $forms->item(0);
            $this->assertSame(1, $xpath->query('.//input[@name="' . $id . '-text"]', $node)->length);
            $this->assertSame(1, $xpath->query('.//input[@name="' . $id . '-hidden"]', $node)->length);
            $this->assertGreaterThan(0, $xpath->query('.//input[@name="' . $id . '-boolean" and @type="radio"]', $node)->length);
            $this->assertSame(1, $xpath->query('.//input[@name="_method" and @value="PUT"]', $node)->length);
            $this->assertSame(1, $xpath->query('.//input[@name="_token"]', $node)->length);
            $this->assertSame(1, $xpath->query('.//input[@name="_population_version" and @value="version-' . $id . '"]', $node)->length);
            $this->assertSame(1, $xpath->query('.//button[@type="submit" and @name="save"]', $node)->length);
            $this->assertSame('multipart/form-data', $node->getAttribute('enctype'));
        }
        $this->assertStringNotContainsString('wannabedatatable', $html);
    }

    public function test_table_has_separate_control_columns_and_accessible_icon_only_buttons(): void
    {
        $cabinet = new Filecabinet();
        $cabinet->forceFill(['id' => 'cabinet', 'population_layout' => 'table']);
        $form = $this->form();
        $form->repeatable = true;
        $html = $this->html([$this->dossier($form, 'a', 0, true), $this->dossier($form, 'b', 1, true)], $cabinet);
        $document = new DOMDocument();
        @$document->loadHTML($html);
        $xpath = new DOMXPath($document);
        $headers = $xpath->query('//table[contains(@class,"population-input-table")]/thead/tr/th[@data-population-control]');
        $keys = [];
        foreach ($headers as $header)
            $keys[] = $header->getAttribute('data-population-control');
        $this->assertSame(['number', 'archive', 'update', 'save', 'cancel'], $keys);
        $creation = $xpath->query('//section[contains(@class,"population-table")]/div[contains(@class,"uk-card-header")]//*[@data-population-create]/a');
        $this->assertSame(1, $creation->length);
        $this->assertStringContainsString('/dossiers/a/createNewInstance', $creation->item(0)->getAttribute('href'));
        $this->assertSame(0, $xpath->query('//tbody//a[contains(@href,"createNewInstance")]')->length);
        foreach (['a', 'b'] as $id) {
            $row = $xpath->query('//tr[@id="dossier' . $id . '"]')->item(0);
            foreach (['archive', 'update', 'save', 'cancel'] as $key) {
                $buttons = $xpath->query('.//td[@data-population-control="' . $key . '"]/*[self::a or self::button]', $row);
                $this->assertSame(1, $buttons->length);
                $button = $buttons->item(0);
                $this->assertSame('', trim($button->textContent));
                $this->assertNotSame('', $button->getAttribute('title'));
                $this->assertSame($button->getAttribute('title'), $button->getAttribute('aria-label'));
                $this->assertTrue($button->hasAttribute('uk-tooltip'));
                $this->assertSame(1, $xpath->query('./i[@aria-hidden="true"]', $button)->length);
            }
            $archive = $xpath->query('.//button[@data-population-archive]', $row)->item(0);
            $this->assertSame('button', $archive->getAttribute('type'));
            $this->assertStringContainsString('/dossiers/' . $id . '/delete', $archive->getAttribute('data-archive-url'));
            $this->assertNotSame('', $archive->getAttribute('data-archive-confirm'));
            $this->assertNotSame('', $archive->getAttribute('data-csrf-token'));
        }
        $this->assertStringNotContainsString(':element', $html);
        $this->assertSame(0, $xpath->query('//*[contains(@class,"ibform-closure-buttons")]')->length);
    }

    public function test_readonly_tables_have_no_create_or_archive_controls(): void
    {
        $cabinet = new Filecabinet();
        $cabinet->forceFill(['id' => 'cabinet', 'population_layout' => 'table']);
        $form = $this->form();
        $form->repeatable = true;
        $dossier = $this->dossier($form, 'readonly', 0, true);
        $document = new DOMDocument();
        @$document->loadHTML($this->html([$dossier], $cabinet, 'show'));
        $xpath = new DOMXPath($document);
        $this->assertSame(0, $xpath->query('//*[@data-population-create or @data-population-archive]')->length);
        $this->assertSame(0, $xpath->query('//th[@data-population-control="archive"]')->length);
    }

    public function test_files_remain_downloadable_in_both_summary_and_table(): void
    {
        $form = $this->form();
        $field = new Formrow();
        $field->forceFill(['id' => 'file', 'name' => 'Attachment', 'type' => 'file', 'table_show' => true]);
        $form->formrows->push($field);
        $dossier = $this->dossier($form, 'with-file');
        $row = new class extends Dossierrow {
            public function getFilePath() { return 'stored.pdf'; }
            public function getRouteClassname() { return 'dossierrow'; }
        };
        $row->forceFill(['id' => 'attachment', 'formrow_id' => 'file']);
        $row->setRelation('formrow', $field);
        $row->setRelation('dossier', $dossier);
        $dossier->setRelation('dossierrows', collect([$row]));
        $cabinet = new Filecabinet();
        $cabinet->forceFill(['id' => 'cabinet', 'population_layout' => 'dl']);
        $this->assertStringContainsString('/dossierrows/attachment/download', $this->html([$dossier], $cabinet, 'show'));
        $this->assertStringContainsString('/dossierrows/attachment/download', PopulationRenderer::value($dossier, $field));
    }
}

class PopulationLayoutDossier extends Dossier
{
    public function getPopulationVersion(): ?string { return $this->population_version_for_test; }
    public function getRouteClassname() { return 'dossier'; }
    public function renderAjaxForm() { return '<form class="population-card"></form>'; }
    public function render() { return '<form class="population-card"></form>'; }
    public function show() { return '<div class="population-card"></div>'; }
}
