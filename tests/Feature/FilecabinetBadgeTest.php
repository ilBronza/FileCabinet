<?php

namespace IlBronza\FileCabinet\Tests\Feature;

use IlBronza\FileCabinet\Models\Dossier;
use IlBronza\FileCabinet\Models\DossierFilecabinet;
use IlBronza\FileCabinet\Models\Filecabinet;
use IlBronza\FileCabinet\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

class FilecabinetBadgeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['dossier' => Dossier::class, 'filecabinet' => Filecabinet::class, 'dossierFilecabinet' => DossierFilecabinet::class] as $name => $class) {
            config()->set('filecabinet.models.'.$name, ['class' => $class, 'table' => $name]);
        }

        Schema::create('filecabinet', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('parent_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('dossier', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->timestamp('populated_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('dossierFilecabinet', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('filecabinet_id');
            $table->string('dossier_id');
            $table->softDeletes();
            $table->timestamps();
        });
    }

    private function cabinet(string $id, ?string $parent = null, bool $deleted = false): void
    {
        DB::table('filecabinet')->insert([
            'id' => $id, 'parent_id' => $parent, 'deleted_at' => $deleted ? now() : null,
        ]);
    }

    private function dossier(string $id, bool $populated = false, bool $deleted = false): void
    {
        DB::table('dossier')->insert([
            'id' => $id, 'populated_at' => $populated ? now() : null, 'deleted_at' => $deleted ? now() : null,
        ]);
    }

    private function attach(string $cabinet, string $dossier, bool $deleted = false): void
    {
        DB::table('dossierFilecabinet')->insert([
            'id' => $cabinet.'-'.$dossier, 'filecabinet_id' => $cabinet, 'dossier_id' => $dossier,
            'deleted_at' => $deleted ? now() : null,
        ]);
    }

    public static function loadingModes(): iterable
    {
        yield 'lazy relations' => [false];
        yield 'eager tree' => [true];
    }

    #[DataProvider('loadingModes')]
    public function test_badges_count_all_levels_and_deduplicate_shared_dossiers_by_id(bool $eager): void
    {
        $this->cabinet('root');
        $this->cabinet('first', 'root');
        $this->cabinet('second', 'root');
        $this->cabinet('grandchild', 'first');
        $this->dossier('direct', true);
        $this->dossier('shared', true);
        $this->dossier('unfinished');
        $this->dossier('other-unfinished');
        $this->attach('root', 'direct');
        $this->attach('root', 'shared');
        $this->attach('first', 'shared');
        $this->attach('grandchild', 'shared');
        $this->attach('grandchild', 'unfinished');
        $this->attach('second', 'shared');
        $this->attach('second', 'other-unfinished');

        $root = $eager
            ? Filecabinet::getChildTreeWithRelatedElements('root', ['dossiers'])
            : Filecabinet::findOrFail('root');

        $this->assertSame('2/4', strip_tags($root->getButtonBadgeText()));
        foreach ($root->getRecursiveChildren() as $child) {
            $this->assertSame('1/2', strip_tags($child->getButtonBadgeText()));
        }
        $this->assertSame(2, $root->getDossiers()->count());
    }

    public function test_a_container_without_direct_dossiers_counts_its_descendants(): void
    {
        $this->cabinet('root');
        $this->cabinet('child', 'root');
        $this->dossier('unfinished');
        $this->attach('child', 'unfinished');

        $this->assertSame('0/1', strip_tags(Filecabinet::findOrFail('root')->getButtonBadgeText()));
    }

    public function test_empty_and_leaf_cabinets_keep_the_completed_over_total_format(): void
    {
        $this->cabinet('empty');
        $this->cabinet('leaf');
        $this->dossier('completed', true);
        $this->attach('leaf', 'completed');

        $this->assertSame('0/0', strip_tags(Filecabinet::findOrFail('empty')->getButtonBadgeText()));
        $this->assertSame('1/1', strip_tags(Filecabinet::findOrFail('leaf')->getButtonBadgeText()));
    }

    public function test_archived_dossiers_links_and_subsections_are_excluded(): void
    {
        $this->cabinet('root');
        $this->cabinet('child', 'root');
        $this->cabinet('archived-child', 'root', true);
        $this->dossier('active', true);
        $this->dossier('archived-dossier', true, true);
        $this->dossier('archived-link', true);
        $this->dossier('archived-subsection', true);
        $this->attach('child', 'active');
        $this->attach('child', 'archived-dossier');
        $this->attach('child', 'archived-link', true);
        $this->attach('archived-child', 'archived-subsection');

        $this->assertSame('1/1', strip_tags(Filecabinet::findOrFail('root')->getButtonBadgeText()));
    }
}
