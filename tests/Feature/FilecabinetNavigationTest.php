<?php

namespace IlBronza\FileCabinet\Tests\Feature;

use DOMDocument;
use DOMXPath;
use IlBronza\Buttons\Button;
use IlBronza\CRUD\Helpers\ModelManagers\CrudModelUpdater;
use IlBronza\FileCabinet\FileCabinet as FileCabinetPackage;
use IlBronza\FileCabinet\Http\Controllers\Filecabinets\FilecabinetEditUpdateController;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Providers\FieldsetsParameters\FilecabinetEditUpdateFieldsetsParameters;
use IlBronza\FileCabinet\Tests\TestCase;
use IlBronza\FormField\FormField;
use IlBronza\Menu\Navbar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Auth\GenericUser;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

if (! class_exists(\App\Http\Controllers\Controller::class)) {
    require_once __DIR__ . '/../Fixtures/AppController.php';
}

class FilecabinetNavigationTest extends TestCase
{
    private string $viewsDirectory;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('app.template', \IlBronza\UikitTemplate\UikitTemplate::class);
        $app['config']->set('filecabinet', require __DIR__ . '/../../config/filecabinet.php');
        $app['config']->set('filecabinet.offline.enabled', false);
        $app->singleton('filecabinet', fn () => new FileCabinetPackage());
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(\IlBronza\Buttons\ButtonsServiceProvider::class);
        $this->app->register(\IlBronza\FormField\FormFieldServiceProvider::class);

        Schema::create(config('filecabinet.models.filecabinet.table'), function (Blueprint $table) {
            $table->string('id')->primary();
            $table->softDeletes();
            $table->timestamps();
        });
        DB::table(config('filecabinet.models.filecabinet.table'))->insert(['id' => 'existing']);
        $this->migration()->up();

        $this->viewsDirectory = sys_get_temp_dir() . '/filecabinet-navigation-' . uniqid();
        mkdir($this->viewsDirectory . '/filecabinet', 0777, true);
        mkdir($this->viewsDirectory . '/compiled');
        file_put_contents($this->viewsDirectory . '/app.blade.php', '<main>@yield(\'content\')</main>@yield(\'layout.offcanvas\')');
        file_put_contents($this->viewsDirectory . '/filecabinet/_populate.blade.php', '<form id="filecabinet-form"></form>');
        config()->set('view.compiled', $this->viewsDirectory . '/compiled');
        $this->app['view']->addNamespace('uikittemplate', $this->viewsDirectory);
        $this->app['view']->addNamespace('filecabinet', [$this->viewsDirectory, __DIR__ . '/../../resources/views']);
        $this->app['translator']->addNamespace('filecabinet', __DIR__ . '/../../resources/lang');
    }

    protected function tearDown(): void
    {
        if (isset($this->viewsDirectory)) {
            (new Filesystem())->deleteDirectory($this->viewsDirectory);
        }

        parent::tearDown();
    }

    protected function defineRoutes($router): void
    {
        require __DIR__ . '/../../routes/filecabinet.php';
    }

    private function migration(): \Illuminate\Database\Migrations\Migration
    {
        return require __DIR__ . '/../../database/migrations/2026_11_12_000003_add_collapsible_menu_to_filecabinets_table.php';
    }

    public function test_existing_cabinets_inherit_config_and_overrides_survive_reload_and_reset(): void
    {
        $cabinet = Filecabinet::findOrFail('existing');
        $this->assertNull($cabinet->collapsible_menu);
        $this->assertFalse($cabinet->usesCollapsibleMenu());

        config()->set('filecabinet.population.collapsible_menu', true);
        $this->assertTrue($cabinet->usesCollapsibleMenu());

        config()->set('filecabinet.population.collapsible_menu', false);
        $cabinet->collapsible_menu = true;
        $cabinet->save();
        $cabinet = $cabinet->fresh();
        $this->assertTrue($cabinet->collapsible_menu);
        $this->assertTrue($cabinet->usesCollapsibleMenu());

        config()->set('filecabinet.population.collapsible_menu', true);
        $cabinet->collapsible_menu = false;
        $cabinet->save();
        $cabinet = $cabinet->fresh();
        $this->assertFalse($cabinet->collapsible_menu);
        $this->assertFalse($cabinet->usesCollapsibleMenu());

        $cabinet->collapsible_menu = null;
        $cabinet->save();
        $cabinet = $cabinet->fresh();
        $this->assertNull($cabinet->collapsible_menu);
        $this->assertTrue($cabinet->usesCollapsibleMenu());
        config()->set('filecabinet.population.collapsible_menu', false);
        $this->assertFalse($cabinet->usesCollapsibleMenu());

        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn($cabinet->getTable(), 'collapsible_menu'));
        $this->assertSame('existing', Filecabinet::findOrFail('existing')->getKey());
    }

    public function test_missing_config_and_new_cabinets_keep_the_fixed_default(): void
    {
        config()->set('filecabinet.population', []);
        $this->assertFalse((new Filecabinet())->usesCollapsibleMenu());
        $this->assertFalse(Filecabinet::findOrFail('existing')->usesCollapsibleMenu());
    }

    public function test_edit_and_update_routes_use_the_crud_controller_and_manager_middleware(): void
    {
        $routes = $this->app['router']->getRoutes();
        $routes->refreshNameLookups();

        foreach (['edit' => 'GET', 'update' => 'PUT'] as $action => $method) {
            $route = $routes->getByName(config('filecabinet.routePrefix') . 'filecabinets.' . $action);
            $this->assertNotNull($route);
            $this->assertContains($method, $route->methods());
            $this->assertSame(FilecabinetEditUpdateController::class . '@' . $action, $route->getActionName());
            $this->assertContains('auth', $route->middleware());
            $this->assertContains('role:' . implode('|', config('filecabinet.roles.manager')), $route->middleware());
        }
    }

    public function test_edit_field_renders_exactly_three_choices_with_the_saved_value_selected(): void
    {
        $parameters = (new FilecabinetEditUpdateFieldsetsParameters())->getFieldsetsParameters()['populationSettings']['fields']['collapsible_menu'];
        $cabinet = Filecabinet::findOrFail('existing');

        foreach ([null, false, true] as $value) {
            $cabinet->collapsible_menu = $value;
            $field = FormField::createFromArray($parameters + ['model' => $cabinet]);
            $document = new DOMDocument();
            @$document->loadHTML($field->render()->render());
            $xpath = new DOMXPath($document);
            $this->assertSame(3, $xpath->query('//input[@type="radio"]')->length);
            $this->assertSame(1, $xpath->query('//input[@checked]')->length);
            $this->assertSame($value === null ? '' : (string) (int) $value, $xpath->query('//input[@checked]')->item(0)->getAttribute('value'));
            foreach (['menu_use_configuration', 'menu_fixed', 'menu_collapsible'] as $label) {
                $this->assertStringContainsString(__('filecabinet::fields.' . $label), $field->render()->render());
            }
        }

        $this->app['request']->setLaravelSession($this->app['session']->driver());
        $this->app['session']->flashInput(['collapsible_menu' => '0']);
        $this->assertSame([0], $field->getFormOldSelected());
        $this->app['session']->flashInput(['collapsible_menu' => '']);
        $this->assertSame([''], $field->getFormOldSelected());
    }

    public function test_crud_updater_saves_all_three_choices_and_rejects_invalid_values(): void
    {
        $cabinet = Filecabinet::findOrFail('existing');
        foreach (['1', '0', '', null] as $value) {
            CrudModelUpdater::saveByRequest($cabinet, new FilecabinetEditUpdateFieldsetsParameters(), Request::create('/', 'PUT', ['collapsible_menu' => $value]));
            $cabinet = $cabinet->fresh();
            $expected = ($value === '' || $value === null) ? null : $value === '1';
            $this->assertSame($expected, $cabinet->collapsible_menu);
        }

        foreach (['unexpected', '2', ['1']] as $value) {
            try {
                CrudModelUpdater::saveByRequest($cabinet, new FilecabinetEditUpdateFieldsetsParameters(), Request::create('/', 'PUT', ['collapsible_menu' => $value]));
                $this->fail('Invalid menu selection must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('collapsible_menu', $exception->errors());
                $this->assertNull($cabinet->fresh()->collapsible_menu);
            }
        }
    }

    public static function layouts(): iterable
    {
        foreach (['populate', 'show'] as $mode) {
            yield "$mode inherits collapsible" => [$mode, true, null, true];
            yield "$mode inherits fixed" => [$mode, false, null, false];
            yield "$mode forces collapsible" => [$mode, false, true, true];
            yield "$mode forces fixed" => [$mode, true, false, false];
        }
    }

    private function navigationNavbar(): Navbar
    {
        $navbar = Navbar::create();
        $root = Button::create(['text' => 'Root', 'href' => '/sections/root']);
        $branch = Button::create(['text' => 'Branch', 'href' => '/sections/branch']);
        $nested = Button::create(['text' => 'Nested branch', 'href' => '/sections/nested']);
        $current = Button::create(['text' => 'Current section', 'href' => '/sections/current', 'active' => true]);
        $sibling = Button::create(['text' => 'Other branch', 'href' => '/sections/other']);
        $siblingNested = Button::create(['text' => 'Other nested branch', 'href' => '/sections/other-nested']);
        $navbar->addButton($root);
        $root->addChild($branch);
        $branch->addChild($nested);
        $nested->addChild($current);
        $current->setContainsActiveElement();
        $root->addChild($sibling);
        $sibling->addChild($siblingNested);
        $siblingNested->addChild(Button::create(['text' => 'Other leaf', 'href' => '/sections/other-leaf']));
        $root->addChild(Button::create(['text' => 'Restricted', 'href' => '/sections/restricted', 'roles' => ['unavailable-role']]));

        return $navbar;
    }

    public function test_navigation_state_keys_use_the_user_root_and_stable_section_links(): void
    {
        $render = function (string $rootHref, array $sections): DOMXPath {
            $navbar = Navbar::create();
            $root = Button::create(['text' => 'Root', 'href' => $rootHref]);
            $navbar->addButton($root);
            foreach ($sections as $href => $text) {
                $section = Button::create(['text' => $text, 'href' => $href]);
                $section->addChild(Button::create(['text' => 'Leaf', 'href' => $href . '/leaf']));
                $root->addChild($section);
            }
            $document = new DOMDocument();
            @$document->loadHTML(view('filecabinet::filecabinet._navigation', compact('navbar'))->render());
            return new DOMXPath($document);
        };
        $scope = fn (DOMXPath $xpath) => $xpath->query('//*[@data-state-key]')->item(0)->getAttribute('data-state-key');
        $key = fn (DOMXPath $xpath) => $xpath->query('//a[@href="/sections/one"]/ancestor::li[1]')->item(0)->getAttribute('data-filecabinet-branch');

        $this->actingAs(new GenericUser(['id' => 'first-user']));
        $initial = $render('/roots/first', ['/sections/one' => 'One', '/sections/two' => 'Two']);
        $reordered = $render('/roots/first', ['/sections/two' => 'Two', '/sections/one' => 'Renamed']);
        $this->assertSame($scope($initial), $scope($reordered));
        $this->assertSame($key($initial), $key($reordered));
        $this->assertNotSame($scope($initial), $scope($render('/roots/second', ['/sections/one' => 'One'])));
        $this->actingAs(new GenericUser(['id' => 'second-user']));
        $this->assertNotSame($scope($initial), $scope($render('/roots/first', ['/sections/one' => 'One'])));
    }

    #[DataProvider('layouts')]
    public function test_layout_uses_the_persisted_override_or_config(string $mode, bool $default, ?bool $override, bool $collapsible): void
    {
        config()->set('filecabinet.population.collapsible_menu', $default);
        DB::table(config('filecabinet.models.filecabinet.table'))->where('id', 'existing')->update(['collapsible_menu' => $override]);

        $html = view('filecabinet::filecabinet.populate', [
            'filecabinet' => Filecabinet::findOrFail('existing'),
            'viewMode' => $mode,
            'navbar' => $this->navigationNavbar(),
        ])->render();
        $document = new DOMDocument();
        @$document->loadHTML($html);
        $xpath = new DOMXPath($document);

        $this->assertSame(1, $xpath->query('//*[@id="filecabinet-sections"]')->length);
        $this->assertSame(1, $xpath->query('//main//form[@id="filecabinet-form"]')->length);
        $this->assertSame((int) $collapsible, $xpath->query('//*[@id="filecabinet-navigation" and @uk-offcanvas]')->length);
        $this->assertSame((int) $collapsible, $xpath->query('//button[@aria-controls="filecabinet-navigation" and @uk-toggle]')->length);
        $this->assertSame(5, $xpath->query('//*[@data-filecabinet-toggle="section"]')->length);
        $this->assertSame(5, $xpath->query('//*[@data-filecabinet-toggle="branch"]')->length);
        $this->assertSame(3, $xpath->query('//*[@data-filecabinet-toggle="section" and @aria-expanded="true"]')->length);
        $this->assertSame(2, $xpath->query('//*[@data-filecabinet-toggle="section" and @aria-expanded="false"]')->length);
        $this->assertSame(0, $xpath->query('//*[@data-filecabinet-navigation]//*[@uk-icon or contains(@class, "uk-icon-button")]')->length);
        $this->assertSame(20, $xpath->query('//*[@data-filecabinet-toggle]//i[contains(@class, "fa-solid")]')->length);
        $this->assertSame(0, $xpath->query('//a[@href="/sections/restricted"]')->length);
        $this->assertSame(1, $xpath->query('//a[@href="/sections/current"]')->length);
        foreach ($xpath->query('//*[@data-filecabinet-toggle="section"]') as $toggle) {
            $target = $xpath->query('//*[@id="' . $toggle->getAttribute('aria-controls') . '"]');
            $this->assertSame(1, $target->length);
            $this->assertSame($toggle->getAttribute('aria-expanded') === 'false', $target->item(0)->hasAttribute('hidden'));
        }

        if ($collapsible) {
            $this->assertSame(1, $xpath->query('//*[@id="filecabinet-navigation"]//nav')->length);
            $this->assertSame(0, $xpath->query('//main//*[@uk-grid]')->length);
            $this->assertSame(0, $xpath->query('//*[contains(@class, "filecabinet-sidebar-sticky")]')->length);
        } else {
            $this->assertSame(1, $xpath->query('//main//*[@uk-grid]//nav')->length);
            $this->assertSame(1, $xpath->query('//main//*[@uk-grid]//form')->length);
            $this->assertSame(1, $xpath->query('//*[contains(@class, "filecabinet-sidebar-sticky")]')->length);
        }

        if ($directory = getenv('FILECABINET_NAVIGATION_FIXTURES')) {
            if (! is_dir($directory)) mkdir($directory, 0777, true);
            file_put_contents($directory . '/' . ($collapsible ? 'collapsible' : 'fixed') . '.html', $html);
        }
    }
}
