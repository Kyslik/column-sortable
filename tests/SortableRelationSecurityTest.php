<?php /** @noinspection PhpUnhandledExceptionInspection */

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Kyslik\ColumnSortable\Exceptions\ColumnSortableException;

// Native return types cannot appear in this file: it must parse on PHP 5.6.
if (PHP_VERSION_ID >= 70000) {
    require_once __DIR__.'/fixtures/SecPhp70Fixtures.php';
}
if (PHP_VERSION_ID >= 70100) {
    require_once __DIR__.'/fixtures/SecPhp71Fixtures.php';
}

/**
 * Request input must never make Sortable call a model method that is not a relation.
 */
class SortableRelationSecurityTest extends \Orchestra\Testbench\TestCase
{

    public static $latestResponse;


    protected function getPackageProviders($app)
    {
        return [\Kyslik\ColumnSortable\ColumnSortableServiceProvider::class];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'sectest');
        $app['config']->set('database.connections.sectest', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }


    /**
     * Not setUp(): this branch's Testbench range (3.5-3.8) declares setUp() both with and without ": void", and
     * PHP 7.0 has no void type, so no single setUp() signature works. @before runs before Testbench boots the app,
     * so the fixtures are registered as an afterApplicationCreated() callback instead.
     *
     * @before
     */
    public function registerSecurityFixtures()
    {
        $this->afterApplicationCreated(function () {
            Schema::create('sec_users', function ($table) {
                $table->increments('id');
                $table->string('name')->nullable();
                $table->timestamps();
            });
            Schema::create('sec_profiles', function ($table) {
                $table->increments('id');
                $table->integer('sec_user_id')->nullable();
                $table->string('phone')->nullable();
                $table->timestamps();
            });
            foreach (['c', 'a', 'b'] as $i => $name) {
                DB::table('sec_users')->insert(['name' => $name]);
                DB::table('sec_profiles')->insert(['sec_user_id' => $i + 1, 'phone' => '55'.$i]);
            }

            SecUser::$depth       = 0;
            SecProfile::$depth    = 0;
            SecUser::$sideEffects = [];
            Model::reguard();
        });

        $this->beforeApplicationDestroyed(function () {
            Model::reguard();
        });
    }


    /**
     * @return ColumnSortableException|null
     */
    private function sortBy($sort, $model = SecUser::class)
    {
        Request::replace(['sort' => $sort, 'direction' => 'asc']);
        try {
            $model::query()->sortable()->get();
        } catch (ColumnSortableException $e) {
            return $e;
        }

        return null;
    }


    private function assertRejected($sort, $model = SecUser::class)
    {
        $e = $this->sortBy($sort, $model);
        $this->assertInstanceOf(ColumnSortableException::class, $e, "?sort=$sort was not rejected");
        $this->assertSame(1, $e->getCode(), "?sort=$sort: wrong exception code");
        $this->assertSame(3, DB::table('sec_users')->count(), "?sort=$sort changed sec_users");
        $this->assertSame([], SecUser::$sideEffects, "?sort=$sort ran a model method");
        $this->assertFalse(Model::isUnguarded(), "?sort=$sort unguarded models");
    }


    private function assertSortsByProfilePhone($sort, $model = SecUser::class)
    {
        Request::replace(['sort' => $sort, 'direction' => 'asc']);
        $sql = $model::query()->sortable()->toSql();
        $this->assertTrue(strpos($sql, 'order by "sec_profiles"."phone" asc') !== false, "?sort=$sort: $sql");
    }


    // ---- methods that must never be called ----------------------------------------------------------------------

    public function testTruncateIsNotCalled()
    {
        $this->assertRejected('truncate.x');
        $this->assertRejected('TRUNCATE.x');
    }


    public function testBuilderMethodsReachedThroughCallAreNotCalled()
    {
        $this->assertRejected('create.x');
    }


    public function testAppMethodWithSideEffectIsNotCalled()
    {
        $this->assertRejected('archiveAll.x');
    }


    public function testSaveAndDeleteAreNotCalled()
    {
        $this->assertRejected('save.x');
        $this->assertRejected('delete.x');
    }


    public function testStaticMethodsAreNotCalled()
    {
        $this->assertRejected('unguard.x');
        $this->assertRejected('purgeAll.x');
    }


    public function testMorphToIsNotARelationName()
    {
        $this->assertRejected('morphTo.x');
    }


    public function testNonRelationReturnTypesAreRejected()
    {
        if (PHP_VERSION_ID >= 70000) {
            $this->assertRejected('label.x', SecTypedUser::class); // : string
        }
        $this->assertRejected('mixedDoc.x');     // @return mixed
        $this->assertRejected('modelDoc.x');     // @return Model (short name not under Relations)
    }


    public function testMethodsWithRequiredParametersAreRejected()
    {
        $this->assertRejected('withArgument.x');
    }


    public function testBodyCheckRejectsAnythingButAnImmediateRelationReturn()
    {
        $this->assertRejected('sideEffectThenRelation.x');
        $this->assertRejected('conditionalRelation.x');
        $this->assertRejected('relationOfOtherObject.x');
    }


    public function testRelationNameMustBeAnIdentifier()
    {
        $this->assertRejected('detail-x.phone');
        $this->assertRejected('1detail.phone');
    }


    public function testRelationsFromIlluminateTraitsAreRejected()
    {
        if ( ! trait_exists('Illuminate\Notifications\Notifiable')) {
            $this->markTestSkipped('illuminate/notifications not installed');
        }
        $this->assertRejected('notifications.x', SecNotifiable::class);
    }


    public function testSortableRelationsIsExclusive()
    {
        $this->assertSortsByProfilePhone('detail.phone', SecListed::class);
        $this->assertRejected('fqcnDoc.phone', SecListed::class);
        $this->assertRejected('truncate.x', SecListed::class);
    }


    // ---- {column}Sortable hook must not re-enter scopeSortable() ------------------------------------------------

    public function testScopeHookDoesNotRecurse()
    {
        foreach (['scope', 'SCOPE', 'sCoPe'] as $sort) {
            SecUser::$depth = 0;
            Request::replace(['sort' => $sort, 'direction' => 'asc']);
            SecUser::query()->sortable()->get();
            $this->assertSame(1, SecUser::$depth, "?sort=$sort re-entered scopeSortable()");
        }
    }


    public function testScopeHookDoesNotRecurseThroughRelation()
    {
        Request::replace(['sort' => 'detail.scope', 'direction' => 'asc']);
        SecUser::query()->sortable()->get();
        $this->assertSame(0, SecProfile::$depth, '?sort=detail.scope entered SecProfile::scopeSortable()');
    }


    // ---- hook resolution and cache ----------------------------------------------------------------------------

    public function testHookIsNeverATraitMethod()
    {
        // SecAliased re-exports the trait's scopeSortable() as traitScopeSortable(), which ends in "Sortable".
        foreach (['traitScope', 'TRAITSCOPE', 'getDefault', 'queryOrder'] as $sort) {
            SecAliased::$depth = 0;
            Request::replace(['sort' => $sort, 'direction' => 'asc']);
            SecAliased::query()->sortable()->get();
            $this->assertSame(1, SecAliased::$depth, "?sort=$sort re-entered the trait");
        }
    }


    public function testHookMustBePublic()
    {
        $this->assertNull($this->sortBy('secret'));
        $this->assertSame([], SecUser::$sideEffects, '?sort=secret called a protected hook');
    }


    public function testPublicHookStillRuns()
    {
        $this->assertNull($this->sortBy('publicHook'));
        $this->assertSame(['publicHookSortable'], SecUser::$sideEffects);
    }


    public function testUnknownRelationNamesAreNotCached()
    {
        $cacheSize = function () {
            $method = new \ReflectionMethod(SecUser::class, 'isRelationMethod');
            $vars   = $method->getStaticVariables();

            return isset($vars['cache']) ? count($vars['cache']) : 0;
        };

        $before = $cacheSize();
        for ($i = 0; $i < 20; $i++) {
            SecUser::$depth = 0;
            $this->assertRejected("noSuchRelation$i.name");
        }
        $this->assertSame($before, $cacheSize(), 'names that are not methods were cached');
    }


    // ---- relations that must keep sorting -------------------------------------------------------------------------

    public function testRelationDeclaredInReadmeStyleStillSorts()
    {
        $this->assertSortsByProfilePhone('detail.phone');        // description-only docblock
        $this->assertSortsByProfilePhone('undocumented.phone');  // no docblock at all
        $this->assertSortsByProfilePhone('chained.phone');       // comment, then a chained where()
        $this->assertSortsByProfilePhone('Detail.phone');        // method names are case-insensitive in PHP
    }


    public function testRelationWithNativeReturnTypeStillSorts()
    {
        if (PHP_VERSION_ID < 70000) {
            $this->markTestSkipped('return types need PHP 7.0');
        }
        $this->assertSortsByProfilePhone('typedDetail.phone', SecTypedUser::class);
        if (PHP_VERSION_ID >= 70100) {
            $this->assertSortsByProfilePhone('nullableTypedDetail.phone', SecNullableTypedUser::class);
        }
    }


    public function testRelationWithDocblockStillSorts()
    {
        $this->assertSortsByProfilePhone('fqcnDoc.phone');
        $this->assertSortsByProfilePhone('shortDoc.phone');
        $this->assertSortsByProfilePhone('genericDoc.phone');
        $this->assertSortsByProfilePhone('nullableDoc.phone');
    }


    public function testBelongsToStillSorts()
    {
        if ( ! method_exists(\Illuminate\Database\Eloquent\Relations\BelongsTo::class, 'getQualifiedForeignKeyName')) {
            // Pre-existing on this branch, unrelated to the security fix: queryJoinBuilder() uses a method added in Laravel 5.8.
            $this->markTestSkipped('BelongsTo sorting needs Laravel 5.8 on this branch');
        }
        Request::replace(['sort' => 'user.name', 'direction' => 'asc']);
        $sql = SecProfile::query()->sortable()->toSql();
        $this->assertTrue(strpos($sql, 'order by "sec_users"."name" asc') !== false, $sql);
    }


    public function testListedRelationStillSorts()
    {
        $this->assertSortsByProfilePhone('detail.phone', SecListed::class);
    }
}


class SecUser extends Model
{

    use \Kyslik\ColumnSortable\Sortable {
        scopeSortable as traitScopeSortable;
    }

    public static $depth = 0;

    public static $sideEffects = [];

    /** Not a hook: protected. */
    protected function secretSortable($query, $direction)
    {
        static::$sideEffects[] = 'secretSortable';

        return $query;
    }

    /** A hook. */
    public function publicHookSortable($query, $direction)
    {
        static::$sideEffects[] = 'publicHookSortable';

        return $query->orderBy('name', $direction);
    }

    protected $table = 'sec_users';

    public $sortable = ['name'];


    /** Depth guard: lets a test observe recursion instead of crashing PHPUnit. */
    public function scopeSortable($query, $defaultParameters = null)
    {
        if (++static::$depth > 5) {
            throw new \RuntimeException('scopeSortable() recursion');
        }

        return $this->traitScopeSortable($query, $defaultParameters);
    }


    // Relations, declared every supported way -------------------------------------------------------------------

    /**
     * Get the profile record associated with the user.
     */
    public function detail()
    {
        return $this->hasOne(SecProfile::class, 'sec_user_id');
    }

    public function undocumented()
    {
        return $this->hasOne(SecProfile::class, 'sec_user_id');
    }

    public function chained()
    {
        // the newest profile
        return $this->hasOne(SecProfile::class, 'sec_user_id')->where('sec_user_id', '>', 0);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function fqcnDoc()
    {
        $relation = $this->hasOne(SecProfile::class, 'sec_user_id');

        return $relation;
    }

    /**
     * @return HasOne
     */
    public function shortDoc()
    {
        $relation = $this->hasOne(SecProfile::class, 'sec_user_id');

        return $relation;
    }

    /**
     * @return HasOne<SecProfile, $this>
     */
    public function genericDoc()
    {
        $relation = $this->hasOne(SecProfile::class, 'sec_user_id');

        return $relation;
    }

    /**
     * @return HasOne|null
     */
    public function nullableDoc()
    {
        $relation = $this->hasOne(SecProfile::class, 'sec_user_id');

        return $relation;
    }


    // Not relations: must never be called ---------------------------------------------------------------------

    public function archiveAll()
    {
        static::$sideEffects[] = 'archiveAll';

        return 'archived';
    }

    public static function purgeAll()
    {
        static::$sideEffects[] = 'purgeAll';
    }

    public function save(array $options = [])
    {
        static::$sideEffects[] = 'save';

        return parent::save($options);
    }

    public function delete()
    {
        static::$sideEffects[] = 'delete';

        return parent::delete();
    }

    /**
     * @return mixed
     */
    public function mixedDoc()
    {
        static::$sideEffects[] = 'mixedDoc';

        return $this->hasOne(SecProfile::class, 'sec_user_id');
    }

    /**
     * @return Model
     */
    public function modelDoc()
    {
        static::$sideEffects[] = 'modelDoc';

        return $this->hasOne(SecProfile::class, 'sec_user_id');
    }

    public function withArgument($foreignKey)
    {
        static::$sideEffects[] = 'withArgument';

        return $this->hasOne(SecProfile::class, $foreignKey);
    }

    public function sideEffectThenRelation()
    {
        static::$sideEffects[] = 'sideEffectThenRelation';

        return $this->hasOne(SecProfile::class, 'sec_user_id');
    }

    public function conditionalRelation()
    {
        static::$sideEffects[] = 'conditionalRelation';
        if (static::$depth >= 0) {
            return $this->hasOne(SecProfile::class, 'sec_user_id');
        }

        return null;
    }

    public function relationOfOtherObject()
    {
        return (new SecMarker())->hasOne(SecProfile::class, 'sec_user_id');
    }
}


class SecMarker extends Model
{

    protected $table = 'sec_users';


    public function hasOne($related, $foreignKey = null, $localKey = null)
    {
        SecUser::$sideEffects[] = 'relationOfOtherObject';

        return parent::hasOne($related, $foreignKey, $localKey);
    }
}


class SecProfile extends Model
{

    use \Kyslik\ColumnSortable\Sortable {
        scopeSortable as traitScopeSortable;
    }

    public static $depth = 0;

    protected $table = 'sec_profiles';

    public $sortable = ['phone'];


    public function scopeSortable($query, $defaultParameters = null)
    {
        if (++static::$depth > 5) {
            throw new \RuntimeException('scopeSortable() recursion');
        }

        return $this->traitScopeSortable($query, $defaultParameters);
    }


    /**
     * @return BelongsTo<SecUser, $this>
     */
    public function user()
    {
        return $this->belongsTo(SecUser::class, 'sec_user_id');
    }
}


class SecListed extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'sec_users';

    public $sortable = ['name'];

    public $sortableRelations = ['detail'];


    public function detail()
    {
        return $this->hasOne(SecProfile::class, 'sec_user_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function fqcnDoc()
    {
        $relation = $this->hasOne(SecProfile::class, 'sec_user_id');

        return $relation;
    }
}


if (trait_exists('Illuminate\Notifications\Notifiable')) {
    class SecNotifiable extends Model
    {

        use \Kyslik\ColumnSortable\Sortable;
        use \Illuminate\Notifications\Notifiable;

        protected $table = 'sec_users';
    }
}


/** Counts entries into the trait's queryOrderBuilder() so that recursion fails the test instead of crashing PHPUnit. */
class SecAliased extends Model
{

    use \Kyslik\ColumnSortable\Sortable {
        scopeSortable as traitScopeSortable;
        queryOrderBuilder as public queryOrderSortable;
    }

    public static $depth = 0;

    protected $table = 'sec_users';

    public $sortable = ['name'];


    private function queryOrderBuilder($query, $sortParameters)
    {
        if (++static::$depth > 5) {
            throw new \RuntimeException('queryOrderBuilder() recursion');
        }

        return $this->queryOrderSortable($query, $sortParameters);
    }
}
