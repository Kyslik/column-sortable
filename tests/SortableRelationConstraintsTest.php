<?php

namespace Kyslik\ColumnSortable\Tests\SortableRelationConstraints;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Kyslik\ColumnSortable\Sortable;

/**
 * Sorting by a relation column joins the rows the relation itself returns: its own conditions (->where(),
 * latestOfMany(), ofMany()) and the related model's global scopes apply. Soft-deleted related rows are left out unless
 * the config, the model or the relation says otherwise. A relation without conditions or scopes is joined as a plain
 * table.
 */
class SortableRelationConstraintsTest extends \Orchestra\Testbench\TestCase
{

    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'relconstraints');
        $app['config']->set('database.connections.relconstraints', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }


    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTables();
    }


    private function seedTables(): void
    {
        Schema::create('rc_users', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->integer('referrer_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('rc_logins', function ($table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->string('ip');
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('rc_notes', function ($table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->string('body');
        });
        Schema::create('rc_images', function ($table) {
            $table->increments('id');
            $table->integer('imageable_id');
            $table->string('imageable_type');
            $table->string('src');
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('rc_posts', function ($table) {
            $table->increments('id');
            $table->integer('user_id');
        });

        $deleted = '2020-01-01 00:00:00';
        // User 3 has no login, image, note or referrer. User 4 is soft-deleted and referred user 1.
        DB::table('rc_users')->insert([
            ['id' => 1, 'name' => 'm', 'referrer_id' => 4, 'deleted_at' => null],
            ['id' => 2, 'name' => 'z', 'referrer_id' => 3, 'deleted_at' => null],
            ['id' => 3, 'name' => 'x', 'referrer_id' => null, 'deleted_at' => null],
            ['id' => 4, 'name' => 'zz', 'referrer_id' => null, 'deleted_at' => $deleted],
        ]);
        // User 1 has two logins. User 2's latest login (id 4) is soft-deleted.
        DB::table('rc_logins')->insert([
            ['id' => 1, 'user_id' => 1, 'ip' => 'b', 'deleted_at' => null],
            ['id' => 2, 'user_id' => 1, 'ip' => 'c', 'deleted_at' => null],
            ['id' => 3, 'user_id' => 2, 'ip' => 'z', 'deleted_at' => null],
            ['id' => 4, 'user_id' => 2, 'ip' => 'a', 'deleted_at' => $deleted],
        ]);
        DB::table('rc_notes')->insert([
            ['id' => 1, 'user_id' => 1, 'body' => 'n'],
            ['id' => 2, 'user_id' => 2, 'body' => 'm'],
        ]);
        // User 1 has two images, the latest is "a". Image 4 belongs to another model with the same id.
        DB::table('rc_images')->insert([
            ['id' => 1, 'imageable_id' => 1, 'imageable_type' => User::class, 'src' => 'b', 'deleted_at' => null],
            ['id' => 2, 'imageable_id' => 1, 'imageable_type' => User::class, 'src' => 'a', 'deleted_at' => null],
            ['id' => 3, 'imageable_id' => 2, 'imageable_type' => User::class, 'src' => 'c', 'deleted_at' => null],
            ['id' => 4, 'imageable_id' => 1, 'imageable_type' => 'other', 'src' => '0', 'deleted_at' => null],
        ]);
        // Post 2's author is soft-deleted.
        DB::table('rc_posts')->insert([
            ['id' => 1, 'user_id' => 1],
            ['id' => 2, 'user_id' => 4],
            ['id' => 3, 'user_id' => 2],
        ]);
    }


    /**
     * Ids of the listed rows in the order ?sort=$sort returns them. SQLite sorts NULL (no related row) first; rows
     * that sort the same come in the order of their id.
     */
    private function ids(string $model, string $sort, string $direction = 'asc'): array
    {
        Request::replace(['sort' => $sort, 'direction' => $direction]);
        $id = $model === Post::class ? 'rc_posts.id' : 'rc_users.id';

        return $model::sortable()->orderBy($id)->pluck($id)->map(fn ($id) => (int) $id)->all();
    }


    private function sql(string $sort): string
    {
        Request::replace(['sort' => $sort, 'direction' => 'asc']);

        return User::sortable()->toSql();
    }


    public function testSoftDeletedRelatedRowsAreLeftOut()
    {
        $this->assertSame([3, 1, 1, 2], $this->ids(User::class, 'login.ip'));
    }


    public function testConfigKeepsSoftDeletedRelatedRows()
    {
        config(['columnsortable.with_trashed_relations' => true]);

        $this->assertSame([3, 2, 1, 1, 2], $this->ids(User::class, 'login.ip'));
    }


    public function testWithTrashedConfigJoinsThePlainTable()
    {
        config(['columnsortable.with_trashed_relations' => true]);
        Request::replace(['sort' => 'login.ip', 'direction' => 'asc']);

        $this->assertSame(
            'select "rc_users".* from "rc_users" left join "rc_logins" on "rc_users"."id" = "rc_logins"."user_id" '
            .'where "rc_users"."deleted_at" is null order by "rc_logins"."ip" asc',
            User::sortable()->toSql()
        );
    }


    public function testRelationWithoutConditionsOrScopesJoinsThePlainTable()
    {
        Request::replace(['sort' => 'note.body', 'direction' => 'asc']);

        $this->assertSame(
            'select "rc_users".* from "rc_users" left join "rc_notes" on "rc_users"."id" = "rc_notes"."user_id" '
            .'where "rc_users"."deleted_at" is null order by "rc_notes"."body" asc',
            User::sortable()->toSql()
        );
        $this->assertSame([3, 2, 1], $this->ids(User::class, 'note.body'));
    }


    public static function modelSettings(): array
    {
        return [
            'list naming the relation' => [UserA::class, false, [3, 2, 1, 1, 2]],
            'list without the relation, config true' => [UserB::class, true, [3, 1, 1, 2]],
            'true' => [UserC::class, false, [3, 2, 1, 1, 2]],
            'false, config true' => [UserD::class, true, [3, 1, 1, 2]],
            'a string is one relation name' => [UserE::class, false, [3, 2, 1, 1, 2]],
            'a string names only that relation' => [UserF::class, false, [3, 1, 1, 2]],
            'null uses the config' => [UserG::class, true, [3, 2, 1, 1, 2]],
            'empty list, config true' => [UserH::class, true, [3, 1, 1, 2]],
        ];
    }


    /**
     * The model's $sortableWithTrashed replaces the config for its relations.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('modelSettings')]
    public function testModelSettingReplacesTheConfig(string $model, bool $config, array $expected)
    {
        config(['columnsortable.with_trashed_relations' => $config]);

        $this->assertSame($expected, $this->ids($model, 'login.ip'));
    }


    public function testRelationOnlyTrashedWinsOverTheConfig()
    {
        config(['columnsortable.with_trashed_relations' => true]);

        $this->assertSame([1, 3, 2], $this->ids(User::class, 'trashedLogin.ip'));
    }


    public function testRelationWithoutTrashedWinsOverTheConfig()
    {
        config(['columnsortable.with_trashed_relations' => true]);

        $this->assertSame([3, 1, 1, 2], $this->ids(User::class, 'loginWithoutTrashed.ip'));
    }


    public function testRelationWithTrashedKeepsSoftDeletedRows()
    {
        $this->assertSame([3, 2, 1, 1, 2], $this->ids(User::class, 'loginWithTrashed.ip'));
    }


    public function testLatestOfManyJoinsOneRowPerParent()
    {
        $this->assertSame([3, 1, 2], $this->ids(User::class, 'latestLogin.ip'));
        $this->assertSame([2, 1, 3], $this->ids(User::class, 'latestLogin.ip', 'desc'));
    }


    /**
     * Only the table's own columns, so the join inside latestOfMany() adds no second "id" or "user_id".
     */
    public function testLatestOfManyJoinsTheColumnsOfTheTable()
    {
        $this->assertStringContainsString(
            'left join (select "rc_logins".* from "rc_logins" inner join (select MAX(',
            $this->sql('latestLogin.ip')
        );
    }


    public static function oneOfMany(): array
    {
        return [
            'latestOfMany()' => ['latestLogin', [3, 2, 1]],
            'oldestOfMany()' => ['oldestLogin', [3, 1, 2]],
            'ofMany() of the highest ip' => ['highestLogin', [3, 2, 1]],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('oneOfMany')]
    public function testOneOfManyPicksItsRow(string $relation, array $expected)
    {
        DB::table('rc_logins')->insert(['id' => 5, 'user_id' => 1, 'ip' => 'zz', 'deleted_at' => null]);

        $this->assertSame($expected, $this->ids(User::class, $relation.'.ip'));
    }


    /**
     * A relation that only adds a join: here it keeps the note of the user who has a login from "z".
     */
    public function testRelationJoinApplies()
    {
        $this->assertSame([1, 3, 2], $this->ids(User::class, 'noteOfUserFromZ.body'));
    }


    public function testLatestOfManyPaginatesEveryParentOnce()
    {
        Request::replace(['sort' => 'latestLogin.ip', 'direction' => 'asc']);

        $page = User::sortable()->paginate(10);

        $this->assertSame(3, $page->total());
        $this->assertSame([3, 1, 2], array_map(fn ($user) => (int) $user->id, $page->items()));
        $this->assertSame(['x', 'm', 'z'], array_map(fn ($user) => $user->name, $page->items()));
    }


    public function testRelationConditionApplies()
    {
        $this->assertSame([3, 1, 2], $this->ids(User::class, 'loginNotB.ip'));
    }


    public function testWhereOnTheJoinedTableFilters()
    {
        Request::replace(['sort' => 'latestLogin.ip', 'direction' => 'asc']);

        $ids = User::sortable()->where('rc_logins.ip', '>', 'c')->pluck('rc_users.id')->map(fn ($id) => (int) $id)->all();

        $this->assertSame([2], $ids);
    }


    public function testHookOnTheRelatedModelOrdersByTheJoinedTable()
    {
        $this->assertSame([2, 1, 3], $this->ids(User::class, 'latestLogin.reverseIp'));
    }


    public function testInnerJoinTypeDropsParentsWithoutARelatedRow()
    {
        config(['columnsortable.join_type' => 'join']);

        $this->assertSame([1, 2], $this->ids(User::class, 'latestLogin.ip'));
    }


    public function testMorphOneLatestOfManyJoinsOneRowOfThisModel()
    {
        $this->assertSame([3, 1, 2], $this->ids(User::class, 'latestImage.src'));
    }


    /**
     * latestOfMany() picks the latest row that is not soft-deleted, as Eloquent does; the setting only decides whether
     * soft-deleted rows are joined, not which row is the latest.
     */
    public function testLatestOfManyWithTheConfigJoinsOneRowPerParent()
    {
        config(['columnsortable.with_trashed_relations' => true]);

        $this->assertSame([3, 1, 2], $this->ids(User::class, 'latestLogin.ip'));
    }


    /**
     * The table prefix is part of the name the SQL uses for the listed table.
     */
    public function testRelationConditionOnThePrefixedParentTableJoinsThePlainTable()
    {
        DB::purge('relconstraints');
        config(['database.connections.relconstraints.prefix' => 'pf_']);
        $this->seedTables();

        $this->assertStringContainsString('left join "pf_rc_logins" on', $this->sql('loginNotNamedAfterUser.ip'));
        $this->assertSame([3, 2, 1, 1, 2], $this->ids(User::class, 'loginNotNamedAfterUser.ip'));
        $this->assertSame([3, 1, 1, 2], $this->ids(User::class, 'login.ip'));
    }


    public function testSelfReferencingRelationLeavesOutASoftDeletedRow()
    {
        $this->assertSame([1, 3, 2], $this->ids(User::class, 'referrer.name'));
        $this->assertSame([2, 1, 3], $this->ids(User::class, 'referrer.name', 'desc'));
    }


    public function testSelfReferencingRelationKeepsASoftDeletedRowWithTheConfig()
    {
        config(['columnsortable.with_trashed_relations' => true]);

        $this->assertSame([3, 2, 1], $this->ids(User::class, 'referrer.name'));
    }


    /**
     * The relation's order picks the one row per parent that ->limit(1) keeps.
     */
    public function testRelationWithALimitJoinsTheRowItsOrderPicks()
    {
        DB::table('rc_logins')->insert(['id' => 5, 'user_id' => 1, 'ip' => 'zz', 'deleted_at' => null]);

        $this->assertSame([3, 2, 1], $this->ids(User::class, 'newestLogin.ip'));
    }


    public function testRelationOrderWithBindingsIsLeftOut()
    {
        $this->assertStringNotContainsString('ip = ?', $this->sql('loginOrderedByRaw.ip'));
        $this->assertSame([3, 1, 1, 2], $this->ids(User::class, 'loginOrderedByRaw.ip'));
    }


    /**
     * The joined rows keep every column of the table, whatever the relation selects.
     */
    public function testRelationSelectingSomeColumnsJoinsEveryColumn()
    {
        $this->assertStringContainsString('left join (select "rc_logins".* from "rc_logins" where', $this->sql('loginIpOnly.ip'));
        $this->assertSame([3, 1, 1, 2], $this->ids(User::class, 'loginIpOnly.ip'));
    }


    public function testCrossJoinTypeJoinsOnTheKeys()
    {
        config(['columnsortable.join_type' => 'crossJoin']);

        $this->assertSame([1, 2], $this->ids(User::class, 'latestLogin.ip'));
    }


    /**
     * PHP method names are case-insensitive, so ?sort=LOGIN.ip sorts by the login relation.
     */
    public function testModelSettingMatchesTheRelationNameInAnyCase()
    {
        $this->assertSame([3, 2, 1, 1, 2], $this->ids(UserA::class, 'LOGIN.ip'));
    }


    public static function conditionsOnTheParentTable(): array
    {
        return [
            'whereColumn()' => ['loginNotNamedAfterUser'],
            'raw SQL' => ['loginNotNamedAfterUserRaw'],
            'raw SQL in another case' => ['loginNotNamedAfterUserRawUppercase'],
            'whereHas() on the listed model' => ['loginOfUserNotNamedQ'],
        ];
    }


    /**
     * The joined rows can't refer to the listed table, so such a relation joins the plain table.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('conditionsOnTheParentTable')]
    public function testRelationConditionOnTheParentTableJoinsThePlainTable(string $relation)
    {
        $this->assertSame([3, 2, 1, 1, 2], $this->ids(User::class, $relation.'.ip'));
    }


    /**
     * A table whose name ends with the listed table's name is another table.
     */
    public function testConditionOnATableWithALongerNameApplies()
    {
        Schema::create('old_rc_users', function ($table) {
            $table->integer('id');
        });

        $this->assertSame([3, 1, 2], $this->ids(User::class, 'loginNotInOldUsers.ip'));
    }


    public static function throwingRelations(): array
    {
        return [
            'scope throws an exception' => ['loginWithFailingScope'],
            'scope throws an error' => ['loginWithBrokenScope'],
            'scope of latestOfMany() throws' => ['latestLoginWithFailingScope'],
        ];
    }


    /**
     * A global scope that can't run here, for example one that needs a logged-in user, leaves the plain table joined.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('throwingRelations')]
    public function testRelationWhoseQueryFailsJoinsThePlainTable(string $relation)
    {
        $this->assertSame([3, 2, 1, 1, 2], $this->ids(User::class, $relation.'.ip'));
    }


    public function testBelongsToLeavesOutASoftDeletedParent()
    {
        $this->assertSame([2, 1, 3], $this->ids(Post::class, 'author.name'));
    }


    public function testBelongsToConditionApplies()
    {
        $this->assertSame([2, 1, 3], $this->ids(Post::class, 'author.name'));
        $this->assertSame([1, 2, 3], $this->ids(Post::class, 'authorNotM.name'));
    }


    public function testBelongsToKeepsASoftDeletedParentWithTheConfig()
    {
        config(['columnsortable.with_trashed_relations' => true]);

        $this->assertSame([1, 3, 2], $this->ids(Post::class, 'author.name'));
    }
}


class User extends Model
{

    use Sortable, SoftDeletes;

    protected $table = 'rc_users';

    public $sortable = ['id', 'name'];


    public function login(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id');
    }


    public function loginWithTrashed(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->withTrashed();
    }


    public function latestLogin(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->latestOfMany();
    }


    public function newestLogin(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->latest('id')->limit(1);
    }


    public function loginOrderedByRaw(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->orderByRaw('ip = ? desc', ['x']);
    }


    public function loginIpOnly(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->select('ip');
    }


    public function loginNotNamedAfterUser(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->whereColumn('rc_logins.ip', '!=', 'rc_users.name');
    }


    public function loginNotNamedAfterUserRaw(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->whereRaw('rc_logins.ip != rc_users.name');
    }


    public function loginNotNamedAfterUserRawUppercase(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->whereRaw('rc_logins.ip != RC_USERS.name');
    }


    public function loginNotInOldUsers(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->whereNotExists(function ($query) {
            $query->from('old_rc_users')->whereColumn('old_rc_users.id', 'rc_logins.id');
        })->where('ip', '!=', 'b');
    }


    public function trashedLogin(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->onlyTrashed();
    }


    public function loginWithoutTrashed(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->withoutTrashed();
    }


    public function loginWithFailingScope(): HasOne
    {
        return $this->hasOne(LoginA::class, 'user_id');
    }


    public function loginWithBrokenScope(): HasOne
    {
        return $this->hasOne(LoginB::class, 'user_id');
    }


    public function latestLoginWithFailingScope(): HasOne
    {
        return $this->hasOne(LoginA::class, 'user_id')->latestOfMany();
    }


    public function oldestLogin(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->oldestOfMany();
    }


    public function highestLogin(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->ofMany('ip', 'max');
    }


    public function noteOfUserFromZ(): HasOne
    {
        return $this->hasOne(Note::class, 'user_id')->join('rc_logins as l', function ($join) {
            $join->on('l.user_id', '=', 'rc_notes.user_id')->where('l.ip', '=', 'z');
        });
    }


    public function loginOfUserNotNamedQ(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->whereHas('user', function ($query) {
            $query->where('name', '!=', 'q');
        });
    }


    public function loginNotB(): HasOne
    {
        return $this->hasOne(Login::class, 'user_id')->where('ip', '!=', 'b');
    }


    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }


    public function note(): HasOne
    {
        return $this->hasOne(Note::class, 'user_id');
    }


    public function latestImage(): MorphOne
    {
        return $this->morphOne(Image::class, 'imageable')->latestOfMany();
    }
}


class UserA extends User
{

    public $sortableWithTrashed = ['login'];
}


class UserB extends User
{

    public $sortableWithTrashed = ['note'];
}


class UserC extends User
{

    public $sortableWithTrashed = true;
}


class UserD extends User
{

    public $sortableWithTrashed = false;
}


class UserE extends User
{

    public $sortableWithTrashed = 'login';
}


class UserF extends User
{

    public $sortableWithTrashed = 'note';
}


class UserG extends User
{

    public $sortableWithTrashed;
}


class UserH extends User
{

    public $sortableWithTrashed = [];
}


class Login extends Model
{

    use SoftDeletes;

    protected $table = 'rc_logins';

    public $sortable = ['ip'];


    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }


    public function reverseIpSortable($query, $direction)
    {
        return $query->orderBy('rc_logins.ip', $direction === 'asc' ? 'desc' : 'asc');
    }
}


/**
 * A global scope that throws, like a tenant scope without a tenant.
 */
class LoginA extends Model
{

    protected $table = 'rc_logins';


    protected static function booted()
    {
        static::addGlobalScope('tenant', function ($query) {
            throw new \RuntimeException('No tenant.');
        });
    }
}


/**
 * A global scope that fails with an Error, like auth()->user()->id for a guest.
 */
class LoginB extends Model
{

    protected $table = 'rc_logins';


    protected static function booted()
    {
        static::addGlobalScope('owner', function ($query) {
            $user = null;
            $query->where('user_id', $user->getKey());
        });
    }
}


class Note extends Model
{

    protected $table = 'rc_notes';

    public $sortable = ['body'];
}


class Image extends Model
{

    use SoftDeletes;

    protected $table = 'rc_images';

    public $sortable = ['src'];
}


class Post extends Model
{

    use Sortable;

    protected $table = 'rc_posts';


    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }


    public function authorNotM(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->where('name', '!=', 'm');
    }
}
