<?php

namespace IlBronza\FileCabinet\Tests\Offline;

use IlBronza\FileCabinet\Models\Dossier;
use IlBronza\FileCabinet\Models\Dossierrow;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Models\DossierFilecabinet;
use IlBronza\FileCabinet\Models\Formrow;
use IlBronza\FileCabinet\Offline\OfflineAccess;
use IlBronza\FileCabinet\Offline\OfflineAssets;
use IlBronza\FileCabinet\Offline\OfflineQuestionnaire;
use IlBronza\FileCabinet\Offline\OfflineSync;
use IlBronza\FileCabinet\Tests\TestCase;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class OfflineOwner extends \Illuminate\Database\Eloquent\Model
{
    public function userCanSee($user = null): bool { return true; }
    public function userCanUpdate($user = null): bool { return true; }
    public function getEditUrl(): string { return '#'; }
    public function getFilecabinetModelName(): string { return 'Azienda prova'; }
}

class OfflineUser extends GenericUser implements AuthorizableContract
{
    public function hasAnyRole(...$roles): bool { return false; }
    public function isSuperadmin(): bool { return false; }
    use Authorizable;
}

class OfflineDossier extends Dossier
{
    public function getDossierable(): ?\Illuminate\Database\Eloquent\Model { return new OfflineOwner; }
    public static bool $failOnTouch = false;
    public function getForeignKey() { return 'dossier_id'; }
    public function userCanSee($user = null) { return (bool) $this->can_edit; }
    public function userCanUpdate($user = null) { return (bool) $this->can_edit; }
    public function touch($attribute = null)
    {
        if (static::$failOnTouch) throw new RuntimeException('Simulated persistence failure');
        return parent::touch($attribute);
    }
}

class OfflineCabinet extends Filecabinet
{
    public function getFilecabinetable(): ?\Illuminate\Database\Eloquent\Model { return new OfflineOwner; }
    public function getCategory(): \IlBronza\Category\Models\Category
    {
        $category = new \IlBronza\Category\Models\Category;
        $category->forceFill(['id' => 'category', 'name' => 'Categoria prova']);
        return $category;
    }
    public static bool $failAfterPopulationCheck = false;
    public function getForeignKey() { return 'filecabinet_id'; }
    public function userCanSee($user = null) { return (bool) $this->can_edit; }
    public function userCanUpdate($user = null) { return (bool) $this->can_edit; }
    public function getName() : ?string { return 'Questionario di prova'; }
    public function checkPopulation()
    {
        $result = parent::checkPopulation();
        if (static::$failAfterPopulationCheck && $this->isPopulated()) throw new RuntimeException('Simulated completion failure');
        return $result;
    }
}

class OfflineReadOnlyDossierrow extends Dossierrow
{
    public function isFormfieldReadOnly() : bool { return true; }
}

class OfflineSyncTest extends TestCase
{
    protected OfflineQuestionnaire $questionnaire;
    protected OfflineSync $sync;
    protected OfflineAccess $access;
    protected ?string $assetsDirectory = null;

    protected function defineEnvironment($app) : void
    {
        parent::defineEnvironment($app);
        $app['config']->set('filecabinet', array_replace_recursive(require __DIR__.'/../../config/filecabinet.php', $app['config']->get('filecabinet')));
        $app['config']->set('media-library.media_model', \Spatie\MediaLibrary\MediaCollections\Models\Media::class);
        $app['config']->set('app.key', str_repeat('x', 32));
        $app['config']->set('filecabinet.routePrefix', 'ibFilecabinet');
        $app['config']->set('filecabinet.offline', ['enabled' => true, 'middleware' => [], 'authorizer' => null]);
        $app['config']->set('filecabinet.defaultRules', ['text' => ['max' => 255], 'textarea' => ['max' => 2048]]);
        $app['config']->set('filecabinet.models.dossier', ['class' => OfflineDossier::class, 'table' => 'filecabinets__dossiers']);
        $app['config']->set('filecabinet.models.filecabinet', ['class' => OfflineCabinet::class, 'table' => 'filecabinets__filecabinets']);
        $app['config']->set('filecabinet.models.dossierFilecabinet', ['class' => DossierFilecabinet::class, 'table' => 'filecabinets___dossier_filecabinets']);
    }

    protected function defineRoutes($router) : void
    {
        require __DIR__ . '/../../routes/offline.php';
    }

    protected function setUp() : void
    {
        parent::setUp();
        $this->app->instance('filecabinet', new \IlBronza\FileCabinet\FileCabinet);
        $this->app->instance('uikittemplate', new \IlBronza\UikitTemplate\UikitTemplate);
        $this->app->register(\IlBronza\Buttons\ButtonsServiceProvider::class);
        $this->app->register(\IlBronza\Menu\MenuServiceProvider::class);
        config(['app.template' => \IlBronza\UikitTemplate\UikitTemplate::class]);
        $fixtureViews = sys_get_temp_dir().'/filecabinet-offline-views';
        if (!is_dir($fixtureViews)) mkdir($fixtureViews, 0777, true);
        file_put_contents($fixtureViews.'/app.blade.php', '<html><body>@yield("layout.offcanvas")@yield("content")</body></html>');
        foreach (['uikittemplate' => \IlBronza\UikitTemplate\UikitTemplate::class, 'form' => \IlBronza\Form\Form::class, 'formfield' => \IlBronza\FormField\FormField::class] as $namespace => $class) {
            $root = dirname((new \ReflectionClass($class))->getFileName(), 2);
            $this->app['view']->addNamespace($namespace, $root.'/resources/views');
            $this->app['translator']->addNamespace($namespace, $root.'/resources/lang');
            if (is_file($root.'/config/'.$namespace.'.php')) config([$namespace => require $root.'/config/'.$namespace.'.php']);
        }
        $this->app['view']->prependNamespace('uikittemplate', $fixtureViews);
        $this->app['translator']->addNamespace('filecabinet', __DIR__.'/../../resources/lang');
        foreach (['dossiers' => new OfflineDossier, 'filecabinets' => new OfflineCabinet] as $segment => $model)
            foreach (['populate','show','edit','update','destroy','createNewInstance','updateFields','pdf','totalPdf','partialPdf','generateTotalPdf','generatePartialPdf'] as $action)
                $this->app['router']->get('/native/'.$segment.'/{'.$model->getRouteClassname().'}/'.$action, fn () => '')
                    ->name($model->getKeyedRouteName($action));
        Schema::create('media', function (Blueprint $table) {
            $table->id(); $table->string('model_type'); $table->string('model_id');
            $table->string('collection_name'); $table->integer('order_column')->nullable(); $table->timestamps();
        });
        OfflineDossier::$failOnTouch = false;
        OfflineCabinet::$failAfterPopulationCheck = false;
        $this->app['view']->addNamespace('filecabinet', __DIR__ . '/../../resources/views');
        Schema::table(config('filecabinet.models.formrow.table'), function (Blueprint $table) {
            $table->boolean('read_only')->default(false);
        });
        Schema::create(config('filecabinet.models.dossier.table'), function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('form_id');
            $table->string('parent_id')->nullable();
            $table->integer('sorting_index')->default(0);
            $table->boolean('can_edit')->default(true);
            $table->timestamp('populated_at')->nullable();
            $table->string('populated_by')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create(config('filecabinet.models.filecabinet.table'), function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('parent_id')->nullable();
            $table->boolean('can_edit')->default(true);
            $table->timestamp('populated_at')->nullable();
            $table->string('populated_by')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create(config('filecabinet.models.dossierFilecabinet.table'), function (Blueprint $table) {
            $table->string('id')->nullable();
            $table->string('dossier_id');
            $table->string('filecabinet_id');
            $table->softDeletes();
            $table->timestamps();
        });
        (require __DIR__ . '/../../database/migrations/2026_10_19_000001_create_offline_sync_receipts_table.php')->up();
        DB::table(config('filecabinet.models.form.table'))->insert(['id' => 'form', 'name' => 'Sezione']);
        DB::table(config('filecabinet.models.dossier.table'))->insert(['id' => 'dossier', 'form_id' => 'form']);
        DB::table(config('filecabinet.models.filecabinet.table'))->insert(['id' => 'cabinet']);
        $this->actingAs(new OfflineUser(['id' => 'user-one']));
        $this->access = new OfflineAccess();
        $this->questionnaire = new OfflineQuestionnaire($this->access);
        $this->sync = new OfflineSync($this->questionnaire, $this->access);
    }

    protected function restrictField(Dossierrow $row, string $action): void
    {
        if (! Schema::hasTable('roles')) {
            Schema::create('roles', function (Blueprint $table): void {
                $table->id();
            });
            config([
                'category.models.category.class' => \IlBronza\Category\Models\Category::class,
                'category.models.category.table' => 'offline_access_categories',
                'category.models.categorizable.table' => 'offline_access_categorizables',
                'category.models.categorizable.class' => \IlBronza\Category\Models\Categorizable::class,
            ]);
            Schema::create('offline_access_categories', function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->softDeletes();
            });
            Schema::create('offline_access_categorizables', function (Blueprint $table): void {
                $table->string('category_id');
                $table->string('categorizable_type');
                $table->string('categorizable_id');
                $table->softDeletes();
            });
        }
        DB::table('accountmanager_model_role_actions')->insert([
            'model_type' => $row->getFormrow()->getMorphClass(),
            'model_id' => $row->formrow_id,
            'action' => $action,
            'role_id' => null,
        ]);
    }

    public function test_field_write_revocation_rejects_offline_sync_without_changing_answers(): void
    {
        $row = $this->row('text', 'original');
        $payload = $this->payload($row, 'changed');
        $this->restrictField($row, 'write');
        $this->assertFalse($this->questionnaire->field($row)['editable']);
        try {
            $this->apply($payload);
            $this->fail('Revoked field must not be written.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            $this->assertSame('original', $row->fresh()->string);
            $this->assertSame(0, DB::table(OfflineSync::TABLE)->count());
        }
    }

    public function test_offline_snapshot_omits_unreadable_fields(): void
    {
        DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert([
            'filecabinet_id' => 'cabinet',
            'dossier_id' => 'dossier',
        ]);
        $hidden = $this->row('text', 'private answer');
        $this->row('text', 'public answer');
        $this->restrictField($hidden, 'read');
        $response = $this->getJson('/filecabinet-manager/offline/api/snapshot/cabinet')->assertOk();
        $response->assertDontSee('private answer')->assertSee('public answer');
        $this->assertCount(1, $response->json('sections.0.fields'));
    }

    public function test_offline_receipt_cannot_replay_values_after_field_read_revocation(): void
    {
        $row = $this->row('text', 'original');
        $payload = $this->payload($row, 'changed');
        $this->apply($payload);
        $this->restrictField($row, 'read');
        $this->expectException(HttpException::class);
        $this->apply($payload);
    }

    public function test_snapshot_resolves_the_same_layout_as_population_and_identifies_columns(): void
    {
        (require __DIR__ . '/../../database/migrations/2026_11_12_000004_add_population_layout_to_forms_and_filecabinets.php')->up();
        DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert(['filecabinet_id' => 'cabinet', 'dossier_id' => 'dossier']);
        $row = $this->row('text', 'Risposta');
        $before = $this->questionnaire->field($row);
        foreach (\IlBronza\FileCabinet\Helpers\PopulationLayout::LAYOUTS as $layout) {
            config(['filecabinet.population.layout' => $layout]);
            $this->getJson('/filecabinet-manager/offline/api/snapshot/cabinet')->assertOk()
                ->assertJsonPath('sections.0.layout', $layout)
                ->assertJsonPath('sections.0.formId', 'form')
                ->assertJsonPath('sections.0.cabinetId', 'cabinet')
                ->assertJsonPath('sections.0.fields.0.formrowId', $row->formrow_id)
                ->assertJsonPath('sections.0.fields.0.schema', $before['schema'])
                ->assertJsonPath('sections.0.fields.0.revision', $before['revision']);
        }
        DB::table(config('filecabinet.models.filecabinet.table'))->where('id', 'cabinet')->update(['population_layout' => 'table_vertical']);
        $this->getJson('/filecabinet-manager/offline/api/snapshot/cabinet')->assertOk()->assertJsonPath('sections.0.layout', 'table_vertical');
        DB::table(config('filecabinet.models.form.table'))->where('id', 'form')->update(['population_layout' => 'cards']);
        $this->getJson('/filecabinet-manager/offline/api/snapshot/cabinet')->assertOk()->assertJsonPath('sections.0.layout', 'cards');
    }

    protected function row(string $type = 'text', mixed $value = null, array $attributes = []) : Dossierrow
    {
        $id = (string) Str::ulid();
        DB::table(config('filecabinet.models.formrow.table'))->insert(array_merge([
            'id' => $id, 'name' => 'Domanda', 'slug' => $id, 'form_id' => 'form', 'type' => $type,
            'parameters' => json_encode(['possibleValues' => [['value' => 'A'], ['value' => 'B']]]),
        ], $attributes));
        $column = match ($type) {
            'boolean' => 'boolean', 'integer', 'decimal' => 'decimal', 'date', 'datetime' => 'timestamp',
            'textarea', 'multipleSelect' => 'text', default => 'string',
        };
        DB::table(config('filecabinet.models.dossierrow.table'))->insert([
            'id' => $id, 'formrow_id' => $id, 'dossier_id' => 'dossier', $column => $value,
        ]);
        return Dossierrow::findOrFail($id);
    }

    protected function payload(Dossierrow $row, mixed $value) : array
    {
        $field = $this->questionnaire->field($row);
        return ['owner' => $this->access->owner(), 'operation_id' => (string) Str::uuid(), 'row_id' => $row->getKey(),
            'schema' => $field['schema'], 'revision' => $field['revision'], 'value' => $value];
    }

    protected function apply(array $payload) : array
    {
        return $this->sync->apply(OfflineDossier::findOrFail('dossier'), $payload);
    }

    public function testAnAcknowledgementLostInTransitCanBeRetriedWithoutRepeatingTheWrite() : void
    {
        $row = $this->row();
        $payload = $this->payload($row, 'Risposta offline');
        $first = $this->apply($payload);
        $this->assertSame('Risposta offline', $row->fresh()->string);
        // A later update must not be overwritten when the old request is retried.
        DB::table($row->getTable())->where('id', $row->getKey())->update(['string' => 'Nuova risposta']);
        $this->assertSame($first, $this->apply($payload));
        $this->assertSame('Nuova risposta', $row->fresh()->string);
        $this->assertSame(1, DB::table(OfflineSync::TABLE)->count());
    }

    public function testConcurrentServerChangesAreReturnedAsAConflict() : void
    {
        $row = $this->row('text', 'Originale');
        $payload = $this->payload($row, 'Locale');
        DB::table($row->getTable())->where('id', $row->getKey())->update(['string' => 'Server']);
        try { $this->apply($payload); $this->fail('Expected conflict'); }
        catch (HttpResponseException $e) {
            $this->assertSame(409, $e->getResponse()->getStatusCode());
            $this->assertSame('Server', $e->getResponse()->getData(true)['field']['value']);
        }
        $this->assertSame('Server', $row->fresh()->string);
        $this->assertSame(0, DB::table(OfflineSync::TABLE)->count());
    }

    public function testSchemaChangesAreDetectedEvenWhenTheValueIsUnchanged() : void
    {
        $row = $this->row();
        $payload = $this->payload($row, 'Locale');
        DB::table($row->formrow->getTable())->where('id', $row->formrow_id)->update(['required' => true]);
        $this->expectException(HttpResponseException::class);
        $this->apply($payload);
    }

    public function testValidationReadOnlyAndUnsupportedFieldsNeverWrite() : void
    {
        foreach ([['text', str_repeat('x', 256), []], ['text', 'Cambio', ['read_only' => true]], ['file', 'fake.pdf', []]] as [$type, $value, $attributes]) {
            $row = $this->row($type, null, $attributes);
            try { $this->apply($this->payload($row, $value)); $this->fail('Expected rejection'); }
            catch (ValidationException | HttpException $e) { $this->assertSame(422, $e instanceof ValidationException ? $e->status : $e->getStatusCode()); }
            $this->assertNull($row->fresh()->string);
        }
        $this->assertSame(0, DB::table(OfflineSync::TABLE)->count());
    }

    public function testNullFalseZeroDatesAndMultipleChoicesSurviveRoundTrip() : void
    {
        foreach ([['text', null], ['boolean', false], ['integer', '0'], ['decimal', '12.3456'], ['date', '2026-10-19'], ['datetime', '2026-10-19T10:25:30'], ['multipleSelect', ['A', 'B']]] as [$type, $value]) {
            $row = $this->row($type);
            $result = $this->apply($this->payload($row, $value));
            $this->assertEquals($value, $result['field']['value'], $type);
        }
        $row = $this->row('multipleSelect');
        $this->expectException(ValidationException::class);
        $this->apply($this->payload($row, ['not-an-option']));
    }

    public function testBlankNumbersAndDatesStayBlankInTheSnapshot() : void
    {
        foreach (['date', 'datetime', 'decimal', 'integer', 'boolean'] as $type)
            $this->assertNull($this->questionnaire->field($this->row($type))['value']);
    }

    public function testSnapshotRespectsTheDossierrowReadOnlyOverride() : void
    {
        $row = $this->row('text', 'Originale');
        config(['filecabinet.models.dossierrow.class' => OfflineReadOnlyDossierrow::class]);
        DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert(['dossier_id' => 'dossier', 'filecabinet_id' => 'cabinet']);
        $this->assertFalse($row->formrow->isReadOnly());

        $this->getJson('/filecabinet-manager/offline/api/snapshot/cabinet')->assertOk()
            ->assertJsonPath('sections.0.fields.0.editable', false)
            ->assertJsonPath('sections.0.fields.0.reason', 'Sola lettura')
            ->assertJsonPath('sections.0.fields.0.value', 'Originale');
    }

    public function testSyncRejectsWritesToADossierrowWithAReadOnlyOverride() : void
    {
        $row = $this->row('text', 'Originale');
        config(['filecabinet.models.dossierrow.class' => OfflineReadOnlyDossierrow::class]);
        DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert(['dossier_id' => 'dossier', 'filecabinet_id' => 'cabinet']);
        $readonlyRow = OfflineReadOnlyDossierrow::findOrFail($row->getKey());

        $this->postJson('/filecabinet-manager/offline/api/sync/cabinet/dossier', $this->payload($readonlyRow, 'Vietato'))
            ->assertUnprocessable();
        $this->assertSame('Originale', $row->fresh()->string);
        $this->assertSame(0, DB::table(OfflineSync::TABLE)->count());
    }

    public function testDossierrowReadOnlyIsRecheckedAfterTheQuestionnaireWasDownloaded() : void
    {
        $row = $this->row('text', 'Originale');
        $payload = $this->payload($row, 'Modifica offline');
        config(['filecabinet.models.dossierrow.class' => OfflineReadOnlyDossierrow::class]);

        try { $this->apply($payload); $this->fail('Expected read-only rejection'); }
        catch (HttpException $e) { $this->assertSame(422, $e->getStatusCode()); }
        $this->assertSame('Originale', $row->fresh()->string);
        $this->assertSame(0, DB::table(OfflineSync::TABLE)->count());
    }

    public function testTheFinalAnswerCompletesEveryAttachedCabinetAndTheirAncestors() : void
    {
        $cabinets = config('filecabinet.models.filecabinet.table');
        DB::table($cabinets)->insert([['id' => 'root'], ['id' => 'other']]);
        DB::table($cabinets)->whereIn('id', ['cabinet', 'other'])->update(['parent_id' => 'root']);
        foreach (['cabinet', 'other'] as $id)
            DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert(['dossier_id' => 'dossier', 'filecabinet_id' => $id]);
        $row = $this->row('boolean', null, ['required' => true]);

        $this->apply($this->payload($row, false));

        $this->assertNotNull(OfflineDossier::findOrFail('dossier')->populated_at);
        foreach (['cabinet', 'other', 'root'] as $id)
            $this->assertNotNull(OfflineCabinet::findOrFail($id)->populated_at, $id);
        $this->assertSame(1, DB::table(OfflineSync::TABLE)->count());
    }

    public function testAnotherIncompleteDossierKeepsTheCabinetIncomplete() : void
    {
        DB::table(config('filecabinet.models.dossier.table'))->insert(['id' => 'other', 'form_id' => 'form']);
        foreach (['dossier', 'other'] as $id)
            DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert(['dossier_id' => $id, 'filecabinet_id' => 'cabinet']);
        $row = $this->row('text', null, ['required' => true]);

        $this->apply($this->payload($row, 'Completo'));

        $this->assertNotNull(OfflineDossier::findOrFail('dossier')->populated_at);
        $this->assertNull(OfflineCabinet::findOrFail('cabinet')->populated_at);
    }

    public function testRelatedAnswersAreAcknowledgedAsOneIdempotentOperation() : void
    {
        $first = $this->row('text', 'Prima');
        $second = $this->row('boolean');
        $payload = $this->payload($first, 'Dopo');
        $payload['related'] = [array_intersect_key($this->payload($second, false), array_flip(['row_id', 'schema', 'revision', 'value']))];
        $response = $this->apply($payload);
        $this->assertSame('Dopo', $first->fresh()->string);
        $this->assertSame(0, (int) $second->fresh()->boolean);
        $this->assertCount(2, $response['fields']);
        $this->assertSame($response, $this->apply($payload));
        $this->assertSame(1, DB::table(OfflineSync::TABLE)->count());
    }

    public function testInvalidRelatedAnswersRollBackTheWholeOperation() : void
    {
        $first = $this->row('text', 'Prima');
        $second = $this->row('integer');
        $payload = $this->payload($first, 'Da annullare');
        $payload['related'] = [array_intersect_key($this->payload($second, 'invalid'), array_flip(['row_id', 'schema', 'revision', 'value']))];
        try { $this->apply($payload); $this->fail('Expected validation failure'); }
        catch (ValidationException $e) { $this->assertSame(422, $e->status); }
        $this->assertSame('Prima', $first->fresh()->string);
        $this->assertNull($second->fresh()->decimal);
        $this->assertSame(0, DB::table(OfflineSync::TABLE)->count());
    }

    public function testRelatedAnswersCannotWriteRowsFromAnotherDossier() : void
    {
        $first = $this->row('text', 'Prima');
        $second = $this->row();
        $payload = $this->payload($first, 'Da annullare');
        $payload['related'] = [array_intersect_key($this->payload($second, 'Estranea'), array_flip(['row_id', 'schema', 'revision', 'value']))];
        DB::table($second->getTable())->where('id', $second->getKey())->update(['dossier_id' => 'other']);
        try { $this->apply($payload); $this->fail('Expected membership failure'); }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {}
        $this->assertSame('Prima', $first->fresh()->string);
        $this->assertSame(0, DB::table(OfflineSync::TABLE)->count());
    }

    public function testANewRequiredFieldRevokesCabinetAndAncestorCompletionOnSync() : void
    {
        $cabinets = config('filecabinet.models.filecabinet.table');
        DB::table($cabinets)->insert(['id' => 'root', 'populated_at' => now()]);
        DB::table($cabinets)->where('id', 'cabinet')->update(['parent_id' => 'root', 'populated_at' => now()]);
        DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert(['dossier_id' => 'dossier', 'filecabinet_id' => 'cabinet']);
        $optional = $this->row('text', 'Risposta precedente');
        $payload = $this->payload($optional, 'Modifica offline');
        DB::table(config('filecabinet.models.dossier.table'))->where('id', 'dossier')->update(['populated_at' => now()]);
        // A new required question was added after the previous completion/download.
        $this->row('text', null, ['required' => true]);

        $this->apply($payload);

        $this->assertNull(OfflineDossier::findOrFail('dossier')->populated_at);
        $this->assertNull(OfflineCabinet::findOrFail('cabinet')->populated_at);
        $this->assertNull(OfflineCabinet::findOrFail('root')->populated_at);
    }

    public function testCompletionFailuresRollBackAnswersDossiersCabinetsAndReceipts() : void
    {
        DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert(['dossier_id' => 'dossier', 'filecabinet_id' => 'cabinet']);
        $row = $this->row('text', null, ['required' => true]);
        OfflineCabinet::$failAfterPopulationCheck = true;

        try { $this->apply($this->payload($row, 'Da annullare')); $this->fail('Expected completion failure'); }
        catch (RuntimeException $e) { $this->assertSame('Simulated completion failure', $e->getMessage()); }
        $this->assertNull($row->fresh()->string);
        $this->assertNull(OfflineDossier::findOrFail('dossier')->populated_at);
        $this->assertNull(OfflineCabinet::findOrFail('cabinet')->populated_at);
        $this->assertSame(0, DB::table(OfflineSync::TABLE)->count());
    }

    public function testFailuresRollBackAnswersAndReceiptsTogether() : void
    {
        $row = $this->row();
        OfflineDossier::$failOnTouch = true;
        try { $this->apply($this->payload($row, 'Da annullare')); $this->fail('Expected failure'); }
        catch (RuntimeException $e) { $this->assertSame('Simulated persistence failure', $e->getMessage()); }
        $this->assertNull($row->fresh()->string);
        $this->assertSame(0, DB::table(OfflineSync::TABLE)->count());
    }

    public function testOperationIdsCannotBeReusedForDifferentAnswers() : void
    {
        $row = $this->row();
        $payload = $this->payload($row, 'Prima');
        $this->apply($payload);
        $payload['value'] = 'Seconda';
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Identificativo di invio già utilizzato.');
        $this->apply($payload);
    }

    public function testAnotherUserAndRevokedPermissionsCannotSyncOrReplay() : void
    {
        $row = $this->row();
        $payload = $this->payload($row, 'Prima');
        $this->apply($payload);
        $this->actingAs(new OfflineUser(['id' => 'user-two']));
        try { $this->apply($payload); $this->fail('Expected wrong-user rejection'); }
        catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        $this->actingAs(new OfflineUser(['id' => 'user-one']));
        DB::table(config('filecabinet.models.dossier.table'))->where('id', 'dossier')->update(['can_edit' => false]);
        try { $this->apply($payload); $this->fail('Expected revoked-access rejection'); }
        catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
    }

    public function testARowCannotBeWrittenThroughAnotherDossier() : void
    {
        $row = $this->row();
        DB::table($row->getTable())->where('id', $row->getKey())->update(['dossier_id' => 'another']);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->apply($this->payload($row, 'No'));
    }

    public function testPublicShellContainsNoAnswersAndApiRequiresAuthentication() : void
    {
        Auth::forgetGuards();
        $this->get('/filecabinet-manager/offline/app')->assertOk()->assertSee('Compilazione offline')->assertDontSee('csrf-token');
        $this->getJson('/filecabinet-manager/offline/api/session')->assertUnauthorized();
        $this->get('/filecabinet-manager/offline/sw.js')->assertOk()->assertHeader('Content-Type', 'application/javascript');
        $this->get('/filecabinet-manager/offline/app.js')->assertNotFound();
        $this->get('/filecabinet-manager/offline/secrets.php')->assertNotFound();
    }

    public function testHttpSnapshotAndSyncEnforceCabinetMembership() : void
    {
        $row = $this->row();
        $this->postJson('/filecabinet-manager/offline/api/sync/cabinet/dossier', $this->payload($row, 'No'))->assertNotFound();
        DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert(['dossier_id' => 'dossier', 'filecabinet_id' => 'cabinet']);
        $this->getJson('/filecabinet-manager/offline/api/snapshot/cabinet')->assertOk()->assertJsonPath('sections.0.fields.0.id', $row->getKey());
        $this->postJson('/filecabinet-manager/offline/api/sync/cabinet/dossier', $this->payload($row, 'Sì'))->assertOk()->assertJsonPath('field.value', 'Sì');
    }

    public function testApplicationAuthorizerAndPoliciesAreRespected() : void
    {
        config(['filecabinet.offline.authorizer' => fn ($model, $user) => false]);
        $this->getJson('/filecabinet-manager/offline/api/snapshot/cabinet')->assertForbidden();
        config(['filecabinet.offline.authorizer' => null]);
        Gate::policy(OfflineCabinet::class, RejectOfflinePolicy::class);
        $this->getJson('/filecabinet-manager/offline/api/snapshot/cabinet')->assertForbidden();
    }

    public function testSnapshotIncludesNestedDossiersAndRechecksTheirPermissions() : void
    {
        $row = $this->row();
        DB::table(config('filecabinet.models.dossierFilecabinet.table'))->insert(['dossier_id' => 'dossier', 'filecabinet_id' => 'cabinet']);
        DB::table(config('filecabinet.models.dossier.table'))->insert(['id' => 'child', 'parent_id' => 'dossier', 'form_id' => 'form']);
        DB::table($row->getTable())->where('id', $row->getKey())->update(['dossier_id' => 'child']);
        $this->getJson('/filecabinet-manager/offline/api/snapshot/cabinet')->assertOk()
            ->assertJsonPath('sections.1.id', 'child')->assertJsonPath('sections.1.fields.0.id', $row->getKey());
        DB::table(config('filecabinet.models.dossier.table'))->where('id', 'child')->update(['can_edit' => false]);
        $this->getJson('/filecabinet-manager/offline/api/snapshot/cabinet')->assertForbidden();
    }

    public function testEditingOneAnswerDoesNotClearOtherAnswersOrRequireTheWholeQuestionnaire() : void
    {
        $emptyRequired = $this->row('text', null, ['required' => true]);
        $untouched = $this->row('text', 'Conservare');
        $changed = $this->row('boolean');
        $this->apply($this->payload($changed, false));
        $this->assertNull($emptyRequired->fresh()->string);
        $this->assertSame('Conservare', $untouched->fresh()->string);
        $this->assertNull(OfflineDossier::findOrFail('dossier')->populated_at);
    }

    protected function publicAssets() : string
    {
        $this->assetsDirectory = sys_get_temp_dir() . '/filecabinet-assets-' . Str::uuid();
        mkdir($this->assetsDirectory . '/js', 0777, true);
        mkdir($this->assetsDirectory . '/css');
        $this->app->usePublicPath($this->assetsDirectory);
        file_put_contents(public_path('js/app.js'), 'console.log("release one");');
        file_put_contents(public_path('css/ilbronza.filecabinet.offline.css'), 'body { color: black; }');
        return $this->assetsDirectory;
    }

    public function test_native_theme_assets_come_from_online_css_and_normalize_leading_slashes(): void
    {
        $this->publicAssets();
        mkdir(public_path('fonts'));
        file_put_contents(public_path('fonts/native.woff2'), 'font bytes');
        file_put_contents(public_path('css/native.css'), '@import url(https://fonts.googleapis.com/css?family=Test); @font-face{src:url(../fonts/native.woff2?v=one)} .legacy{background:url(../missing.png)}');
        $assets = new OfflineAssets;
        $style = $assets->versionedLocalAsset(url('/').'//css/native.css');
        $this->assertStringStartsWith(url('/').'/css/native.css?id=', $style);
        $this->assertSame(['https://fonts.googleapis.com/css?family=Test', url('/fonts/native.woff2').'?v=one'], $assets->dependencies([$style]));
        $this->assertNull($assets->versionedLocalAsset('https://other.example/css/native.css'));
        $this->assertNull($assets->versionedLocalAsset(url('/filecabinet-manager/offline/api/session')));
    }

    protected function tearDown() : void
    {
        if ($this->assetsDirectory)
            $this->app['files']->deleteDirectory($this->assetsDirectory);
        parent::tearDown();
    }

    public function testShellAndWorkerUseTheSameVersionedMixAssets() : void
    {
        $this->publicAssets();
        file_put_contents(public_path('mix-manifest.json'), json_encode([
            '/js/app.js' => '/js/app.js?id=release-one',
            '/css/ilbronza.filecabinet.offline.css' => '/css/ilbronza.filecabinet.offline.css?id=style-one',
        ]));
        $this->get('/filecabinet-manager/offline/app')->assertOk()->assertSee('/js/app.js?id=release-one', false)
            ->assertSee('/css/ilbronza.filecabinet.offline.css?id=style-one', false)->assertDontSee('store.js');
        $assets = new OfflineAssets();
        $before = $assets->worker();
        $this->assertStringContainsString('app.js?id=release-one', $before);
        file_put_contents(public_path('mix-manifest.json'), json_encode(['/js/app.js' => '/js/app.js?id=release-two']));
        $this->assertNotSame($before, $assets->worker());
    }

    public function testUnversionedBuildsAreFingerprintedAndExtraChunksKeepTheirLoadOrder() : void
    {
        $this->publicAssets();
        file_put_contents(public_path('mix-manifest.json'), json_encode(['/js/app.js' => '/js/app.js']));
        config(['filecabinet.offline.assets.scripts' => ['js/manifest.js', 'js/vendor.js', 'js/app.js']]);
        config(['filecabinet.offline.assets.cache' => ['fonts/example.woff2']]);
        $assets = new OfflineAssets();
        $urls = $assets->urls();
        $this->assertStringEndsWith('/js/manifest.js', $urls['scripts'][0]);
        $this->assertStringEndsWith('/js/vendor.js', $urls['scripts'][1]);
        $this->assertStringContainsString('/js/app.js?id=', $urls['scripts'][2]);
        $this->assertStringContainsString('fonts', $assets->worker());
        $before = $assets->worker();
        file_put_contents(public_path('js/app.js'), 'console.log("release two");');
        $this->assertNotSame($before, $assets->worker());
    }
}

class RejectOfflinePolicy
{
    public function update($user, $model) { return false; }
}
