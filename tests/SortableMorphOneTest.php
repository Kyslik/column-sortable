<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Kyslik\ColumnSortable\Exceptions\ColumnSortableException;

/**
 * Sorting by a MorphOne relation column joins the related table on the id and the type column, so rows of other
 * models that share the same id are never joined. See https://github.com/Kyslik/column-sortable/pull/143.
 */
class SortableMorphOneTest extends \Orchestra\Testbench\TestCase
{

    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'morphonetest');
        $app['config']->set('database.connections.morphonetest', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }


    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('mo_users', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->integer('legacy_id')->nullable();
        });
        Schema::create('mo_posts', function ($table) {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('mo_images', function ($table) {
            $table->increments('id');
            $table->integer('imageable_id');
            $table->string('imageable_type');
            $table->string('src');
        });
        Schema::create('mo_nodes', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->integer('owner_id')->nullable();
            $table->string('owner_type')->nullable();
        });

        // Users and posts share the ids 1-3. Sorted by their own image src, the users are 2, 3, 1 and user 4 has none.
        // The posts' images sort the other way, so joining them too would show up in the order and the row count.
        DB::table('mo_users')->insert([
            ['id' => 1, 'name' => 'ann', 'legacy_id' => 3],
            ['id' => 2, 'name' => 'bob', 'legacy_id' => 1],
            ['id' => 3, 'name' => 'cid', 'legacy_id' => 2],
            ['id' => 4, 'name' => 'dan', 'legacy_id' => null],
        ]);
        DB::table('mo_posts')->insert([['id' => 1, 'name' => 'p1'], ['id' => 2, 'name' => 'p2'], ['id' => 3, 'name' => 'p3']]);
        DB::table('mo_images')->insert([
            ['imageable_id' => 1, 'imageable_type' => MoUser::class, 'src' => 'zeta.png'],
            ['imageable_id' => 2, 'imageable_type' => MoUser::class, 'src' => 'alpha.png'],
            ['imageable_id' => 3, 'imageable_type' => MoUser::class, 'src' => 'mu.png'],
            ['imageable_id' => 1, 'imageable_type' => MoPost::class, 'src' => 'aaa.png'],
            ['imageable_id' => 2, 'imageable_type' => MoPost::class, 'src' => 'zzz.png'],
            ['imageable_id' => 3, 'imageable_type' => MoPost::class, 'src' => 'bbb.png'],
        ]);
    }


    protected function tearDown(): void
    {
        Relation::morphMap([], false);
        Relation::requireMorphMap(false);

        parent::tearDown();
    }


    private function sortBy($sort, $direction = 'asc')
    {
        Request::replace(['sort' => $sort, 'direction' => $direction]);
    }


    private function ids($models)
    {
        return array_map('intval', $models->pluck('id')->all());
    }


    public function testSortsByTheRelatedColumnAndJoinsOnlyThisModelsRows()
    {
        $this->sortBy('image.src');
        $users = MoUser::sortable()->get();

        // SQLite sorts NULL first: user 4 has no image and is kept by the left join.
        $this->assertSame([4, 2, 3, 1], $this->ids($users));
        $this->assertSame(['dan', 'bob', 'cid', 'ann'], $users->pluck('name')->all(), 'the listed model keeps its own columns');

        $this->sortBy('image.src', 'desc');
        $this->assertSame([1, 3, 2, 4], $this->ids(MoUser::sortable()->get()));
    }


    public function testTheOtherModelGetsItsOwnRows()
    {
        $this->sortBy('image.src');

        $this->assertSame([1, 3, 2], $this->ids(MoPost::sortable()->get()));
    }


    public function testMorphMapAliasIsUsedForTheTypeColumn()
    {
        Relation::enforceMorphMap(['user' => MoUser::class, 'post' => MoPost::class]);
        DB::table('mo_images')->where('imageable_type', MoUser::class)->update(['imageable_type' => 'user']);
        DB::table('mo_images')->where('imageable_type', MoPost::class)->update(['imageable_type' => 'post']);

        $this->sortBy('image.src');

        $this->assertSame([4, 2, 3, 1], $this->ids(MoUser::sortable()->get()));
    }


    public function testRelationWithExplicitColumnsOrderByAndWithoutGlobalScopes()
    {
        $this->sortBy('cover.src', 'desc');

        $this->assertSame([1, 3, 2, 4], $this->ids(MoUser::sortable()->get()));
    }


    public function testRelationWithoutReturnTypeIsAccepted()
    {
        $this->sortBy('avatar.src');

        $this->assertSame([4, 2, 3, 1], $this->ids(MoUser::sortable()->get()));
    }


    public function testSelfReferencingMorphOneUsesTheAliasForTheTypeColumn()
    {
        DB::table('mo_nodes')->insert([
            ['id' => 1, 'name' => 'root-a', 'owner_id' => null, 'owner_type' => null],
            ['id' => 2, 'name' => 'root-b', 'owner_id' => null, 'owner_type' => null],
            ['id' => 3, 'name' => 'zz-pin', 'owner_id' => 1, 'owner_type' => MoNode::class],
            ['id' => 4, 'name' => 'aa-pin', 'owner_id' => 2, 'owner_type' => MoNode::class],
            ['id' => 5, 'name' => '00-other', 'owner_id' => 1, 'owner_type' => MoPost::class],
        ]);
        $this->sortBy('pin.name', 'desc');

        $nodes = MoNode::whereNull('mo_nodes.owner_id')->sortable()->get();

        $this->assertSame([1, 2], $this->ids($nodes));
        $this->assertSame(['root-a', 'root-b'], $nodes->pluck('name')->all());
    }


    public function testJoinCarriesTheTypeConditionAndItsBinding()
    {
        $this->sortBy('image.src');
        $query = MoUser::sortable();

        $this->assertStringContainsString(
            'left join "mo_images" on "mo_users"."id" = "mo_images"."imageable_id" and "mo_images"."imageable_type" = ?',
            $query->toSql()
        );
        $this->assertSame([MoUser::class], $query->getBindings());
    }


    public function testInnerJoinTypeDropsRowsWithoutARelatedRow()
    {
        config(['columnsortable.join_type' => 'join']);
        $this->sortBy('image.src');

        $this->assertSame([2, 3, 1], $this->ids(MoUser::sortable()->get()));
    }


    public function testPaginationCountsAndBindsWithAWhereClause()
    {
        // The type binding sits in the join, the name binding in the where: the count query needs both, in order.
        $this->sortBy('image.src');

        $page = MoUser::where('mo_users.name', '!=', 'cid')->sortable()->paginate(2);

        $this->assertSame(3, $page->total());
        $this->assertSame([4, 2], $this->ids($page->getCollection()));
    }


    public function testWithCountIsKept()
    {
        $this->sortBy('image.src', 'desc');

        $users = MoUser::withCount('images')->sortable()->get();

        $this->assertSame([1, 3, 2, 4], $this->ids($users));
        $this->assertSame([1, 1, 1, 0], array_map('intval', $users->pluck('images_count')->all()));
    }


    public function testDefaultSortParameterUsesTheRelation()
    {
        Request::replace([]);

        $this->assertSame([1, 3, 2, 4], $this->ids(MoUser::sortable(['image.src' => 'desc'])->get()));
    }


    public function testCustomLocalKey()
    {
        // Images point at users.legacy_id here: user 2 has legacy id 1 (zeta), user 3 has 2 (alpha), user 1 has 3 (mu).
        $this->sortBy('legacyImage.src');

        $this->assertSame([4, 3, 1, 2], $this->ids(MoUser::sortable()->get()));
    }


    public function testDocblockOnlyRelationIsAccepted()
    {
        $this->sortBy('photo.src');

        $this->assertSame([4, 2, 3, 1], $this->ids(MoUser::sortable()->get()));
    }


    public function testSortableRelationsAllowList()
    {
        $this->sortBy('image.src');
        $this->assertSame([4, 2, 3, 1], $this->ids(MoListedUser::sortable()->get()));

        $this->sortBy('avatar.src');
        $this->expectException(ColumnSortableException::class);
        $this->expectExceptionMessage("Relation 'avatar' does not exist.");

        MoListedUser::sortable()->get();
    }


    public function testSortableHookOnTheRelatedModel()
    {
        // MoImage::srcLengthSortable() orders by the length of the joined src, then by src.
        $this->sortBy('image.srcLength');

        $this->assertSame([4, 3, 1, 2], $this->ids(MoUser::sortable()->get()));
    }


    public function testUnknownColumnOfTheRelatedModelIsIgnored()
    {
        $this->sortBy('image.secret');

        $query = MoUser::sortable();

        $this->assertStringNotContainsString('order by', $query->toSql());
        $this->assertCount(4, $query->get());
    }


    public function testMorphManyIsStillRejected()
    {
        $this->sortBy('images.src');

        $this->expectException(ColumnSortableException::class);
        $this->expectExceptionMessage("Relation 'images' is not instance of HasOne, MorphOne or BelongsTo.");

        MoUser::sortable()->get();
    }


    public function testMorphToIsRejected()
    {
        $this->sortBy('imageable.name');

        $this->expectException(ColumnSortableException::class);
        $this->expectExceptionMessage("Relation 'imageable' is not instance of HasOne, MorphOne or BelongsTo.");

        MoImage::sortable()->get();
    }
}


class MoUser extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'mo_users';

    public $timestamps = false;


    public function image(): MorphOne
    {
        return $this->morphOne(MoImage::class, 'imageable');
    }


    public function cover(): MorphOne
    {
        return $this->morphOne('MoImage', 'imageable', 'imageable_type', 'imageable_id')->orderBy('created_at', 'desc')->withoutGlobalScopes();
    }


    public function avatar()
    {
        return $this->morphOne(MoImage::class, 'imageable');
    }


    public function legacyImage(): MorphOne
    {
        return $this->morphOne(MoImage::class, 'imageable', null, null, 'legacy_id');
    }


    /**
     * @return MorphOne
     */
    public function photo()
    {
        return $this->morphOne(MoImage::class, 'imageable');
    }


    public function images(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(MoImage::class, 'imageable');
    }
}


class MoListedUser extends MoUser
{

    public $sortableRelations = ['image'];


    public function getMorphClass()
    {
        return MoUser::class;
    }
}


class MoPost extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'mo_posts';

    public $timestamps = false;


    public function image(): MorphOne
    {
        return $this->morphOne(MoImage::class, 'imageable');
    }
}


class MoImage extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'mo_images';

    public $timestamps = false;

    public $sortable = ['src'];


    public function srcLengthSortable($query, $direction)
    {
        return $query->orderByRaw('length(mo_images.src) '.$direction)->orderBy('mo_images.src', $direction);
    }


    public function imageable(): \Illuminate\Database\Eloquent\Relations\MorphTo
    {
        return $this->morphTo();
    }
}


class MoNode extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'mo_nodes';

    public $timestamps = false;

    public $sortable = ['name'];


    public function pin(): MorphOne
    {
        return $this->morphOne(MoNode::class, 'owner');
    }
}
