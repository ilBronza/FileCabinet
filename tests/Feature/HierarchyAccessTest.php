<?php

namespace IlBronza\FileCabinet\Tests\Feature;

use IlBronza\AccountManager\Authorization\ModelAccess;
use IlBronza\AccountManager\Models\Role;
use IlBronza\Category\Models\Category;
use IlBronza\FileCabinet\Helpers\HierarchyAccess;
use IlBronza\FileCabinet\Helpers\PopulationAccess;
use IlBronza\FileCabinet\Helpers\PopulationRenderer;
use IlBronza\FileCabinet\Models\Dossier;
use IlBronza\FileCabinet\Models\Dossierrow;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Models\Form;
use IlBronza\FileCabinet\Models\Formrow;
use IlBronza\FileCabinet\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

if (! class_exists(\App\Http\Controllers\Controller::class))
    require_once __DIR__ . '/../Fixtures/AppController.php';

class AccessTestUser extends \Illuminate\Foundation\Auth\User
{
    protected $table = 'access_users';
    public function isSuperadmin(): bool { return false; }
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'access_user_roles', 'user_id', 'role_id');
    }
    public function hasAnyRole($roles): bool
    {
        return $this->roles()->whereIn('name', $roles)->exists();
    }
}

class HierarchyAccessTest extends TestCase
{
    private Form $form;
    private Formrow $field;
    private Dossier $dossier;
    private Dossierrow $row;
    private Filecabinet $cabinet;
    private Category $category;
    private AccessTestUser $reader;
    private AccessTestUser $writer;
    private Role $readerRole;
    private Role $writerRole;

    protected function getPackageProviders($app): array
    {
        return array_merge(parent::getPackageProviders($app), [\Spatie\Permission\PermissionServiceProvider::class]);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('filecabinet', require __DIR__ . '/../../config/filecabinet.php');
        $app['config']->set('category.models.category', [
            'class' => Category::class,
            'table' => 'access_categories',
        ]);
        $app['config']->set('category.models.categorizable.table', 'access_categorizables');
        $app['config']->set('category.models.categorizable.class', \IlBronza\Category\Models\Categorizable::class);
        $app['config']->set('permission.models.role', Role::class);
        $app['config']->set('accountmanager.models.role.table', 'roles');
        $app['config']->set('permission.table_names.roles', 'roles');
    }

    protected function defineRoutes($router): void
    {
        $router->put('/form-update/{form}', fn () => abort(400))->name('ibFilecabinetforms.update');
        $router->get('/access-test/{type}/{key}', [\IlBronza\FileCabinet\Http\Controllers\Access\ModelAccessController::class, 'edit'])->name('ibFilecabinetaccess.edit');
        $router->put('/access-test/{type}/{key}', [\IlBronza\FileCabinet\Http\Controllers\Access\ModelAccessController::class, 'update'])->name('ibFilecabinetaccess.update');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->app->instance('filecabinet', new \IlBronza\FileCabinet\FileCabinet);
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('access_users', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
        Schema::create('access_user_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
        });
        $this->readerRole = new Role;
        $this->readerRole->forceFill(['name' => 'reader', 'guard_name' => 'web'])->save();
        $this->writerRole = new Role;
        $this->writerRole->forceFill(['name' => 'writer', 'guard_name' => 'web'])->save();
        $this->reader = new AccessTestUser;
        $this->reader->save();
        $this->reader->roles()->attach($this->readerRole);
        $this->writer = new AccessTestUser;
        $this->writer->save();
        $this->writer->roles()->attach($this->writerRole);
        $this->actingAs($this->reader);

        // These persisted resources use explicit relations, including a real shared pivot.
        Schema::create(config('filecabinet.models.dossier.table'), function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('form_id');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create(config('filecabinet.models.filecabinet.table'), function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create(config('filecabinet.models.dossierFilecabinet.table'), function (Blueprint $table): void {
            $table->string('dossier_id');
            $table->string('filecabinet_id');
            $table->softDeletes();
        });
        Schema::create('access_categories', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('access_categorizables', function (Blueprint $table): void {
            $table->string('category_id');
            $table->string('categorizable_type');
            $table->string('categorizable_id');
            $table->softDeletes();
        });
        DB::table(config('filecabinet.models.form.table'))->insert(['id' => 'form', 'name' => 'Form']);
        DB::table(config('filecabinet.models.formrow.table'))->insert([
            'id' => 'field',
            'form_id' => 'form',
            'name' => 'Protected field',
            'slug' => 'protected',
            'type' => 'text',
        ]);
        DB::table(config('filecabinet.models.dossier.table'))->insert(['id' => 'dossier', 'form_id' => 'form']);
        DB::table(config('filecabinet.models.filecabinet.table'))->insert(['id' => 'cabinet']);
        DB::table('access_categories')->insert(['id' => 'category']);
        $this->form = Form::findOrFail('form')->setRelation('categories', collect());
        $this->field = Formrow::findOrFail('field')->setRelation('form', $this->form);
        $this->category = Category::findOrFail('category');
        $this->cabinet = Filecabinet::findOrFail('cabinet');
        $this->cabinet->category_id = 'category';
        $this->cabinet->setRelation('category', $this->category);
        $this->dossier = Dossier::findOrFail('dossier')->setRelation('form', $this->form);
        $this->dossier->setRelation('filecabinets', collect([$this->cabinet]));
        $this->dossier->setRelation('children', collect());
        $owner = new class extends Model {
            public function userCanSee(): bool { return true; }
            public function userCanUpdate(): bool { return true; }
            public function userCanDelete(): bool { return true; }
        };
        $this->dossier->setRelation('dossierable', $owner);
        $this->cabinet->setRelation('filecabinetable', $owner);
        $this->row = new Dossierrow;
        $this->row->forceFill(['id' => 'answer', 'formrow_id' => 'field', 'string' => 'secret']);
        $this->row->setRelation('formrow', $this->field)->setRelation('dossier', $this->dossier);
        $this->dossier->setRelation('dossierrows', collect([$this->row]));
    }

    public function test_no_rows_inherit_the_existing_owner_permissions(): void
    {
        $this->assertTrue(PopulationAccess::canRead($this->row));
        $this->assertTrue(PopulationAccess::canUpdate($this->row));
        $this->assertTrue(PopulationAccess::canDelete($this->row));
    }

    public function test_each_level_can_only_restrict_and_actions_are_independent(): void
    {
        $this->cabinet->setActionRoles('write', [$this->readerRole->id, $this->writerRole->id]);
        (new ModelAccess)->replace($this->category, 'write', [$this->writerRole->id]);
        $this->field->setActionRoles('write', [$this->readerRole->id]);
        $this->assertTrue(PopulationAccess::canRead($this->row));
        $this->assertFalse(PopulationAccess::canUpdate($this->row));
        $this->assertTrue(PopulationAccess::canDelete($this->row));
        $this->field->setActionRoles('write', null);
        $this->actingAs($this->writer);
        $this->assertTrue(PopulationAccess::canUpdate($this->row));
        $this->form->setActionRoles('delete', []);
        $this->assertFalse(PopulationAccess::canDelete($this->row));
        $this->assertTrue(PopulationAccess::canUpdate($this->row));
    }

    public function test_denied_read_blocks_write_delete_and_rendered_answers(): void
    {
        $this->field->setActionRoles('read', []);
        $this->field->setActionRoles('write', [$this->readerRole->id]);
        $this->assertFalse(PopulationAccess::canRead($this->row));
        $this->assertFalse(PopulationAccess::canUpdate($this->row));
        $this->assertFalse(PopulationAccess::canDelete($this->row));
        $this->assertCount(0, PopulationRenderer::rows($this->dossier));
        $this->assertCount(0, $this->dossier->getPdfDossierrows());
    }

    public function test_legacy_get_mutations_cannot_bypass_write_restrictions(): void
    {
        $this->field->setActionRoles('write', []);
        foreach (['move', 'condense', 'clone'] as $action) {
            $request = \Illuminate\Http\Request::create('/legacy/field', 'GET');
            $route = new \Illuminate\Routing\Route(['GET'], 'legacy/{formrow}', ['uses' => 'LegacyController@' . $action, 'controller' => 'LegacyController@' . $action]);
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);
            try {
                (new \IlBronza\FileCabinet\Http\Middleware\AuthorizeModelAccess)->handle($request, fn () => response('unsafe'));
                $this->fail('GET mutation must require write access.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
    }

    public function test_shared_media_access_methods_cannot_bypass_field_permissions(): void
    {
        $this->assertTrue($this->row->userCanSee());
        $this->assertTrue($this->row->userCanDelete());
        $this->field->setActionRoles('delete', []);
        $this->assertFalse($this->row->userCanDelete());
        $this->assertSame('', $this->row->getAjaxDeleteInstanceUrl());
        $this->field->setActionRoles('read', []);
        $this->assertFalse($this->row->userCanSee());
        $this->assertFalse($this->row->userCanUpdate());
    }

    public function test_category_and_cabinet_ancestors_cannot_be_overridden(): void
    {
        DB::table('access_categories')->insert(['id' => 'parent-category']);
        $parent = Category::findOrFail('parent-category');
        $this->category->parent_id = $parent->id;
        $this->category->setRelation('parent', $parent);
        (new ModelAccess)->replace($parent, 'read', []);
        $this->form->setActionRoles('read', [$this->readerRole->id]);
        $this->assertFalse(HierarchyAccess::allows($this->row, 'read'));
    }

    public function test_shared_dossier_respects_all_linked_cabinets(): void
    {
        DB::table(config('filecabinet.models.filecabinet.table'))->insert(['id' => 'restricted']);
        $restricted = Filecabinet::findOrFail('restricted');
        $restricted->setActionRoles('write', []);
        $this->dossier->setRelation('filecabinets', collect([$this->cabinet, $restricted]));
        $this->assertFalse(PopulationAccess::canUpdate($this->row));
        $this->assertTrue(PopulationAccess::canRead($this->row));
    }

    public function test_parent_deletion_checks_protected_descendants(): void
    {
        $this->field->setActionRoles('delete', []);
        $this->expectException(HttpException::class);
        PopulationAccess::authorize($this->dossier, 'delete');
    }

    private function settingsPayload(): array
    {
        return [
            'access_read_mode' => 'roles',
            'access_read_roles' => [$this->readerRole->id],
            'access_write_mode' => 'deny',
            'access_delete_mode' => 'inherit',
        ];
    }

    public function test_http_editor_denies_non_managers_and_unknown_types(): void
    {
        $this->put('/access-test/form/form', $this->settingsPayload())->assertForbidden();
        $this->put('/access-test/user/1', $this->settingsPayload())->assertNotFound();
        $this->assertDatabaseCount('accountmanager_model_role_actions', 0);
    }

    public function test_http_editor_renders_the_saved_modes_and_role_selection_with_crud(): void
    {
        config(['filecabinet.roles.manager' => ['reader']]);
        $this->app->instance('uikittemplate', new \IlBronza\UikitTemplate\UikitTemplate);
        $this->app->register(\IlBronza\Buttons\ButtonsServiceProvider::class);
        $this->app->register(\IlBronza\Menu\MenuServiceProvider::class);
        config(['app.template' => \IlBronza\UikitTemplate\UikitTemplate::class]);
        $views = sys_get_temp_dir() . '/access-editor-views';
        if (! is_dir($views)) mkdir($views, 0777, true);
        file_put_contents($views . '/app.blade.php', '<html><body>@yield("content")</body></html>');
        foreach (['uikittemplate' => \IlBronza\UikitTemplate\UikitTemplate::class, 'form' => \IlBronza\Form\Form::class, 'formfield' => \IlBronza\FormField\FormField::class] as $namespace => $class) {
            $root = dirname((new \ReflectionClass($class))->getFileName(), 2);
            $this->app['view']->addNamespace($namespace, $root . '/resources/views');
            $this->app['translator']->addNamespace($namespace, $root . '/resources/lang');
            if (is_file($root . '/config/' . $namespace . '.php'))
                config([$namespace => require $root . '/config/' . $namespace . '.php']);
        }
        $this->app['view']->prependNamespace('uikittemplate', $views);
        $this->app['translator']->addNamespace('filecabinet', __DIR__ . '/../../resources/lang');
        $this->app['session']->regenerateToken();
        $this->form->setActionRoles('write', []);
        $this->get('/access-test/form/form')->assertOk()
            ->assertSee('access_read_mode')->assertSee('access_write_roles')
            ->assertSee(__('filecabinet::access.deny'))->assertSee('reader');
    }

    public function test_http_editor_saves_all_three_modes_and_can_repair_self_denial(): void
    {
        config(['filecabinet.roles.manager' => ['reader']]);
        $this->form->setActionRoles('read', []);
        $this->put('/access-test/form/form', $this->settingsPayload())->assertRedirect();
        $access = new ModelAccess;
        $this->assertSame([(string) $this->readerRole->id], $access->roles($this->form, 'read'));
        $this->assertSame([], $access->roles($this->form, 'write'));
        $this->assertNull($access->roles($this->form, 'delete'));
    }

    public function test_http_editor_rejects_invalid_roles_atomically(): void
    {
        config(['filecabinet.roles.manager' => ['reader']]);
        $payload = $this->settingsPayload();
        $payload['access_read_roles'] = [999999];
        $this->putJson('/access-test/form/form', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('accountmanager_model_role_actions', 0);
    }

    public function test_forged_editor_and_full_form_inputs_are_rejected_before_persistence(): void
    {
        $this->field->setActionRoles('write', []);
        foreach ([['field' => 'answer', 'value' => 'injected'], ['answer' => 'injected']] as $payload) {
            try {
                PopulationAccess::authorizeInput($this->dossier, \Illuminate\Http\Request::create('/update', 'PUT', $payload));
                $this->fail('Protected values must be rejected.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
                $this->assertSame('secret', $this->row->string);
            }
        }
    }

    public function test_permission_editor_requires_manager_and_rejects_arbitrary_model_types(): void
    {
        $this->assertFalse(\IlBronza\FileCabinet\Helpers\AccessSettings::canManage($this->form));
        $this->assertSame(['filecabinet', 'category', 'form', 'formrow'], array_keys(\IlBronza\FileCabinet\Helpers\AccessSettings::models()));
    }
}
