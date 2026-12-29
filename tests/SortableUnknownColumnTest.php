<?php

namespace Kyslik\ColumnSortable\Tests\SortableUnknownColumn;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Kyslik\ColumnSortable\Exceptions\ColumnSortableException;
use Kyslik\ColumnSortable\Sortable;
use Kyslik\ColumnSortable\SortableLink;

/**
 * A request may name a column the model can't sort by: one not in $sortable (or, without $sortable, not in the table),
 * not in $sortableAs, and without a hook. By default the query is then left unsorted. With default_for_unknown_column it
 * is sorted by the default instead, as if the request had no sort.
 */
class SortableUnknownColumnTest extends \Orchestra\Testbench\TestCase
{

    private const UNSORTED = 'select * from "users"';

    private const PROFILE_JOIN = 'select "users".* from "users" left join "profiles" on "users"."id" = "profiles"."user_id"';

    private const TEAM_JOIN = 'select "users".* from "users" left join "teams" on "users"."team_id" = "teams"."id"';


    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'unknowncolumn');
        $app['config']->set('database.connections.unknowncolumn', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }


    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->string('email');
            $table->unsignedInteger('team_id')->nullable();
        });

        Schema::create('teams', function ($table) {
            $table->increments('id');
            $table->string('name');
        });

        Schema::create('profiles', function ($table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->string('phone');
        });
    }


    public static function unknownColumns(): array
    {
        return [
            'column' => ['nope', self::UNSORTED],
            'relation column' => ['profile.nope', self::PROFILE_JOIN],
            'belongs to column' => ['team.nope', self::TEAM_JOIN],
            '"0"' => ['0', self::UNSORTED],
            'table column outside $sortable' => ['id', self::UNSORTED],
        ];
    }


    public static function unknownSorts(): array
    {
        return array_map(fn ($case) => [$case[0]], self::unknownColumns());
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('unknownColumns')]
    public function testUnknownColumnLeavesTheQueryUnsortedByDefault(string $sort, string $expected)
    {
        Request::replace(['sort' => $sort, 'direction' => 'asc']);

        $this->assertSame($expected, User::sortable(['name' => 'desc'])->toSql());
        $this->assertSame(['sort' => $sort, 'direction' => 'asc'], request()->only(['sort', 'direction']));
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('unknownSorts')]
    public function testUnknownColumnFallsBackToTheDefault(string $sort)
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => $sort, 'direction' => 'asc']);

        $this->assertSame('select * from "users" order by "users"."name" desc', User::sortable(['name' => 'desc'])->toSql());
        $this->assertSame(['sort' => 'name', 'direction' => 'desc'], request()->only(['sort', 'direction']));
    }


    public function testUnknownColumnFallsBackToTheFirstSortableColumn()
    {
        config(['columnsortable.default_for_unknown_column' => true, 'columnsortable.default_first_column' => true]);
        Request::replace(['sort' => 'nope', 'direction' => 'desc']);

        $this->assertSame('select * from "users" order by "users"."email" asc', User::sortable()->toSql());
        $this->assertSame(['sort' => 'email', 'direction' => 'asc'], request()->only(['sort', 'direction']));
    }


    public function testFallbackKeepsTheRequestWhenRequestModificationIsOff()
    {
        config(['columnsortable.default_for_unknown_column' => true, 'columnsortable.allow_request_modification' => false]);
        Request::replace(['sort' => 'nope', 'direction' => 'asc']);

        $this->assertSame('select * from "users" order by "users"."name" desc', User::sortable(['name' => 'desc'])->toSql());
        $this->assertSame(['sort' => 'nope', 'direction' => 'asc'], request()->only(['sort', 'direction']));
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('unknownColumns')]
    public function testUnknownColumnWithoutADefaultStaysUnsorted(string $sort, string $expected)
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => $sort, 'direction' => 'asc']);

        $this->assertSame($expected, User::sortable()->toSql());
        $this->assertSame(['sort' => $sort, 'direction' => 'asc'], request()->only(['sort', 'direction']));
    }


    public static function defaultsThatDontSort(): array
    {
        return [
            'empty array' => [[]],
            'empty string' => [''],
            'empty column' => [['' => 'desc']],
            'unknown column' => [['nope' => 'desc']],
            'list holding a direction' => [['desc']],
            'unknown relation column' => [['profile.nope' => 'desc']],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('defaultsThatDontSort')]
    public function testUnknownColumnWithADefaultThatDoesntSortStaysUnsorted($default)
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => 'profile.nope', 'direction' => 'asc']);

        $this->assertSame(self::PROFILE_JOIN, User::sortable($default)->toSql());
        $this->assertSame(['sort' => 'profile.nope', 'direction' => 'asc'], request()->only(['sort', 'direction']));
    }


    public static function sortableColumns(): array
    {
        return [
            'schema column' => ['email', 'select * from "users" order by "users"."email" asc'],
            '$sortableAs' => ['posts_count', 'select * from "users" order by "posts_count" asc'],
            'hook' => ['full', 'select * from "users" order by "name" asc, "email" asc'],
            'relation column' => ['profile.phone', self::PROFILE_JOIN.' order by "profiles"."phone" asc'],
            'relation $sortableAs' => ['profile.calls_count', self::PROFILE_JOIN.' order by "calls_count" asc'],
            'relation hook' => ['profile.area', self::PROFILE_JOIN.' order by "phone" asc'],
            'belongs to column' => ['team.name', self::TEAM_JOIN.' order by "teams"."name" asc'],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('sortableColumns')]
    public function testSortableColumnIsUsed(string $sort, string $expected)
    {
        Request::replace(['sort' => $sort, 'direction' => 'asc']);
        $this->assertSame($expected, User::sortable(['name' => 'desc'])->toSql());

        config(['columnsortable.default_for_unknown_column' => true]);
        $this->assertSame($expected, User::sortable(['name' => 'desc'])->toSql());
        $this->assertSame(['sort' => $sort, 'direction' => 'asc'], request()->only(['sort', 'direction']));
    }


    public function testJoinErrorStillThrows()
    {
        config(['columnsortable.default_for_unknown_column' => true, 'columnsortable.join_type' => 'nope']);
        Request::replace(['sort' => 'profile.nope', 'direction' => 'asc']);

        $this->expectException(ColumnSortableException::class);

        User::sortable(['name' => 'desc'])->toSql();
    }


    public function testHookRunsOnce()
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => 'full', 'direction' => 'asc']);
        User::$hookCalls = 0;

        User::sortable(['name' => 'desc'])->toSql();

        $this->assertSame(1, User::$hookCalls);
    }


    public static function refusedRelations(): array
    {
        return [
            'unknown relation' => ['nope.name', false],
            'unknown relation with the option' => ['nope.name', true],
            'has many' => ['posts.nope', false],
            'has many with the option' => ['posts.nope', true],
            'morph to' => ['commentable.nope', false],
            'morph to with the option' => ['commentable.nope', true],
            'method that is not a relation' => ['fullSortable.nope', false],
            'method that is not a relation with the option' => ['fullSortable.nope', true],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('refusedRelations')]
    public function testRelationThatCantBeSortedThrows(string $sort, bool $defaultForUnknownColumn)
    {
        config(['columnsortable.default_for_unknown_column' => $defaultForUnknownColumn]);
        Request::replace(['sort' => $sort, 'direction' => 'asc']);

        User::$hookCalls = 0;

        try {
            User::sortable(['name' => 'desc'])->toSql();
            $this->fail('No exception.');
        } catch (ColumnSortableException $e) {
            $this->assertSame(0, User::$hookCalls);
        }
    }


    public function testWheresAndBindingsAreKept()
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => 'profile.nope', 'direction' => 'asc']);

        $query = User::where('users.id', '>', 5)->sortable(['name' => 'desc'])->where('email', 'a');

        $this->assertSame('select * from "users" where "users"."id" > ? and "email" = ? order by "users"."name" desc', $query->toSql());
        $this->assertSame([5, 'a'], $query->getBindings());
    }


    public static function defaultsForAScope(): array
    {
        return [
            'default that sorts' => [['name' => 'desc'], 'nope'],
            'no default' => [null, 'nope'],
            'no default, relation column' => [null, 'profile.nope'],
            'default that does not sort' => [['nope' => 'desc'], 'nope'],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('defaultsForAScope')]
    public function testOrWhereInAScopeStaysInParentheses(?array $default, string $sort)
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => $sort, 'direction' => 'asc']);

        $this->assertStringContainsString(
            'where "team_id" = ? and ("users"."name" = ? or "users"."name" = ?)',
            User::where('team_id', 1)->listing($default)->toSql()
        );
    }


    public function testOrWhereInAScopeDoesntReturnFilteredRows()
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => 'nope', 'direction' => 'asc']);
        User::insert([
            ['name' => 'a', 'email' => 'a1', 'team_id' => 1],
            ['name' => 'b', 'email' => 'b1', 'team_id' => 1],
            ['name' => 'b', 'email' => 'b2', 'team_id' => 2],
        ]);

        $this->assertSame(['b1', 'a1'], User::where('team_id', 1)->listing(['name' => 'desc'])->pluck('email')->all());
    }


    public function testOrWhereInAWhereHasStaysInParentheses()
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => 'nope', 'direction' => 'asc']);

        $sql = User::whereHas('profile', function ($query) {
            $query->sortable(['phone' => 'desc'])->where('phone', '1')->orWhere('phone', '2');
        })->toSql();

        $this->assertStringContainsString('"users"."id" = "profiles"."user_id" and ("phone" = ? or "phone" = ?)', $sql);
    }


    public function testOrWhereInTheDefaultsHookStaysInParentheses()
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => 'nope', 'direction' => 'asc']);

        $this->assertSame(
            'select * from "users" where "team_id" = ? and ("name" = ? or "name" = ?) order by "name" desc',
            User::where('team_id', 1)->sortable(['picked' => 'desc'])->toSql()
        );
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('defaultsForAScope')]
    public function testTheQueryObjectIsKept(?array $default, string $sort)
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => $sort, 'direction' => 'asc']);

        $query = User::query();
        $base  = $query->getQuery();

        $this->assertSame($base, $query->sortable($default)->getQuery());
    }


    public function testTheDefaultsHookSeesTheDefaultInTheRequest()
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => 'nope', 'direction' => 'asc']);

        User::sortable(['picked' => 'desc'])->toSql();

        $this->assertSame(['sort' => 'picked', 'direction' => 'desc'], User::$hookRequest);
    }


    public function testTheScopesDefaultWinsOverTheFirstSortableColumn()
    {
        config(['columnsortable.default_for_unknown_column' => true, 'columnsortable.default_first_column' => true]);
        Request::replace(['sort' => 'nope', 'direction' => 'asc']);

        $this->assertSame('select * from "users" order by "users"."name" desc', User::sortable(['name' => 'desc'])->toSql());
    }


    public function testConfigWithoutTheOptionLeavesTheQueryUnsorted()
    {
        $config = config('columnsortable');
        unset($config['default_for_unknown_column']);
        config(['columnsortable' => $config]);
        Request::replace(['sort' => 'nope', 'direction' => 'asc']);

        $this->assertSame(self::UNSORTED, User::sortable(['name' => 'desc'])->toSql());
    }


    public function testASortAnotherModelCanUseIsKeptWhenRequestModificationIsOff()
    {
        config(['columnsortable.default_for_unknown_column' => true, 'columnsortable.allow_request_modification' => false]);
        Request::replace(['sort' => 'email', 'direction' => 'asc']);

        $this->assertSame('select * from "users" order by "users"."email" asc', User::sortable()->toSql());
        $this->assertSame('select * from "teams" order by "teams"."name" desc', Team::sortable(['name' => 'desc'])->toSql());
        $this->assertSame('select * from "users" order by "users"."email" asc', User::sortable()->toSql());
    }


    public static function columnLookups(): array
    {
        return [
            '$sortable, known column' => [User::class, 'name', false, 0],
            '$sortable, known column, with the option' => [User::class, 'name', true, 0],
            '$sortable, unknown column, with the option' => [User::class, 'nope', true, 0],
            'no $sortable, known column' => [Team::class, 'name', false, 1],
            'no $sortable, known column, with the option' => [Team::class, 'name', true, 1],
            'no $sortable, unknown column' => [Team::class, 'nope', false, 1],
            'no $sortable, unknown column, with the option' => [Team::class, 'nope', true, 2],
            'relation without $sortable, known column' => [User::class, 'team.name', false, 1],
            'relation without $sortable, known column, with the option' => [User::class, 'team.name', true, 1],
        ];
    }


    /**
     * Only a model without $sortable reads the table's columns from the database, once per column checked.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('columnLookups')]
    public function testColumnLookupsInTheDatabase(string $model, string $sort, bool $defaultForUnknownColumn, int $expected)
    {
        config(['columnsortable.default_for_unknown_column' => $defaultForUnknownColumn]);
        Request::replace(['sort' => $sort, 'direction' => 'asc']);

        DB::enableQueryLog();
        $model::sortable(['name' => 'desc'])->toSql();

        $lookups = array_filter(array_column(DB::getQueryLog(), 'query'), fn ($sql) => str_contains($sql, 'pragma_table'));
        $this->assertCount($expected, $lookups);
    }


    public function testLinkShowsTheDefaultSort()
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => 'nope', 'direction' => 'asc']);

        User::sortable(['name' => 'desc'])->toSql();

        $this->assertSame(
            '<a href="http://localhost?sort=name&direction=asc">Name</a> <i class="fa fa-sort-alpha-desc"></i>',
            SortableLink::render(['name', 'Name'])
        );
    }
}


class User extends Model
{

    use Sortable;

    protected $table = 'users';

    public $sortable = ['email', 'name'];

    public $sortableAs = ['posts_count'];

    public static $hookCalls = 0;

    public static $hookRequest;


    public function scopeListing($query, $default)
    {
        return $query->sortable($default)->where('users.name', 'a')->orWhere('users.name', 'b');
    }


    public function pickedSortable($query, $direction)
    {
        self::$hookRequest = request()->only(['sort', 'direction']);

        return $query->where('name', 'a')->orWhere('name', 'b')->orderBy('name', $direction);
    }


    public function team()
    {
        return $this->belongsTo(Team::class, 'team_id');
    }


    public function profile()
    {
        return $this->hasOne(Profile::class, 'user_id');
    }


    public function posts()
    {
        return $this->hasMany(Post::class, 'user_id');
    }


    public function commentable()
    {
        return $this->morphTo();
    }


    public function fullSortable($query, $direction)
    {
        self::$hookCalls++;

        return $query->orderBy('name', $direction)->orderBy('email', $direction);
    }
}


class Profile extends Model
{

    use Sortable;

    protected $table = 'profiles';

    public $sortableAs = ['calls_count'];


    public function areaSortable($query, $direction)
    {
        return $query->orderBy('phone', $direction);
    }
}


class Team extends Model
{

    use Sortable;

    protected $table = 'teams';
}


class Post extends Model
{

    use Sortable;

    protected $table = 'posts';
}
