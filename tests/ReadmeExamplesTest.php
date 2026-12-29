<?php

namespace Kyslik\ColumnSortable\Tests\ReadmeExamples;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Kyslik\ColumnSortable\Exceptions\ColumnSortableException;

/**
 * The README's examples, run as written against a real database. When an example in the README changes, change it here
 * too.
 */
class ReadmeExamplesTest extends \Orchestra\Testbench\TestCase
{

    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'readmetest');
        $app['config']->set('database.connections.readmetest', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }


    private function seedTables()
    {
        Schema::create('users', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('last_ip')->nullable();
            $table->timestamps();
        });
        Schema::create('user_details', function ($table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->string('address');
            $table->string('phone_number');
        });
        Schema::create('posts', function ($table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->string('title');
        });

        DB::table('users')->insert([['id' => 1, 'name' => 'ann'], ['id' => 2, 'name' => 'bob'], ['id' => 3, 'name' => 'cid']]);
        DB::table('user_details')->insert([
            ['user_id' => 1, 'address' => 'Zeta st', 'phone_number' => '300'],
            ['user_id' => 2, 'address' => 'Alpha st', 'phone_number' => '100'],
            ['user_id' => 3, 'address' => 'Mu st', 'phone_number' => '200'],
        ]);
        Schema::create('logins', function ($table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->string('ip');
            $table->timestamp('deleted_at')->nullable();
        });
        // Bob's latest login is soft-deleted.
        DB::table('logins')->insert([
            ['id' => 1, 'user_id' => 1, 'ip' => '10.0.0.5', 'deleted_at' => null],
            ['id' => 2, 'user_id' => 1, 'ip' => '10.0.0.1', 'deleted_at' => null],
            ['id' => 3, 'user_id' => 2, 'ip' => '10.0.0.3', 'deleted_at' => null],
            ['id' => 4, 'user_id' => 2, 'ip' => '10.0.0.0', 'deleted_at' => '2020-01-01 00:00:00'],
        ]);
        DB::table('posts')->insert([
            ['user_id' => 1, 'title' => 'a'], ['user_id' => 1, 'title' => 'b'], ['user_id' => 1, 'title' => 'c'],
            ['user_id' => 2, 'title' => 'd'],
        ]);
    }


    private function sortBy($sort, $direction = 'asc')
    {
        Request::replace(['sort' => $sort, 'direction' => $direction]);
    }


    /**
     * The rows of a paginator or a collection. collect() of a paginator would give its array form instead.
     */
    private function rows($users)
    {
        return collect($users instanceof \Illuminate\Pagination\AbstractPaginator ? $users->items() : $users);
    }


    private function names($users)
    {
        return $this->rows($users)->pluck('name')->all();
    }


    public function testDefaultSortingParameters()
    {
        $this->seedTables();
        $user = new User();

        // Alternatives, one per page load: the default is merged into the request (allow_request_modification), so
        // a second call in the same request would see it as the request's sort.
        $this->assertSame(['ann', 'bob', 'cid'], $this->names($user->sortable('name')->paginate(10)));
        Request::replace([]);
        $this->assertSame(['ann', 'bob', 'cid'], $this->names((new User())->sortable(['name'])->paginate(10)));
        Request::replace([]);
        $this->assertSame(['cid', 'bob', 'ann'], $this->names((new User())->sortable(['name' => 'desc'])->paginate(10)));
        Request::replace([]);
        $this->assertStringContainsString('order by "users"."name" desc', (new User())->sortable(['name' => 'desc'])->toSql());
    }


    public function testDefaultForUnknownColumn()
    {
        $this->seedTables();
        $this->sortBy('nope', 'asc');
        $this->assertStringNotContainsString('order by', (new User())->sortable(['name' => 'desc'])->toSql());

        config(['columnsortable.default_for_unknown_column' => true]);
        $this->assertSame(['cid', 'bob', 'ann'], $this->names((new User())->sortable(['name' => 'desc'])->paginate(10)));
    }


    public function testSortingFromTheRequest()
    {
        $this->seedTables();
        $this->sortBy('name', 'desc');

        $this->assertSame(['cid', 'bob', 'ann'], $this->names((new User())->sortable()->paginate(10)));
    }


    public function testPaginationLinksKeepTheSortParameters()
    {
        $this->seedTables();
        $this->sortBy('name', 'desc');

        $links = (string) (new User())->sortable()->paginate(1)->withQueryString()->links();

        $this->assertStringContainsString('sort=name&amp;direction=desc&amp;page=2', $links);
    }


    public function testBladeExamples()
    {
        Route::get('custom', function () {
            return '';
        })->name('my.custom.route');
        $this->app['router']->getRoutes()->refreshNameLookups();

        $html = Blade::render(implode("\n", [
            " @sortablelink('column', 'Title', ['parameter' => 'smile'],  ['rel' => 'nofollow'])",
            " @sortablelink('name')",
            " @sortablelink('name', 'Username')",
            " @sortablelink('address', trans('fields.address'), ['filter' => 'active, visible'])",
            " @sortablelink('address', trans('fields.address'), ['filter' => 'active, visible'], ['class' => 'btn btn-block', 'rel' => 'nofollow', 'href' => route('my.custom.route')])",
        ]));

        $this->assertStringContainsString('<a href="http://localhost?parameter=smile&sort=column&direction=asc" rel="nofollow">Title</a>', $html);
        $this->assertStringContainsString('<a href="http://localhost?sort=name&direction=asc">Name</a>', $html, 'title defaults to the column name, ucfirst-formatted');
        $this->assertStringContainsString('<a href="http://localhost?sort=name&direction=asc">Username</a>', $html);
        $this->assertStringContainsString('<a href="http://localhost?filter=active%2C+visible&sort=address&direction=asc">Fields.address</a>', $html);
        $this->assertStringContainsString('<a class="btn btn-block" href="http://localhost/custom?filter=active%2C+visible&sort=address&direction=asc" rel="nofollow">Fields.address</a>', $html);
    }


    public function testSortableUrlBladeExamples()
    {
        Request::replace(['search' => 'ann']);

        $html = Blade::render(implode("\n", [
            '<option value="@sortableurl(\'name\')">Name</option>',
            '<option value="@sortableurl(\'name\', [\'direction\' => \'desc\'])">Name Z-A</option>',
        ]));

        $this->assertStringContainsString('<option value="http://localhost?search=ann&amp;sort=name&amp;direction=asc">Name</option>', $html);
        $this->assertStringContainsString('<option value="http://localhost?search=ann&amp;sort=name&amp;direction=desc">Name Z-A</option>', $html);
    }


    public function testAnchorAttributeEscapingExamples()
    {
        $html = Blade::render(implode("\n", [
            "@sortablelink('name', 'Name', [], ['title' => \$user->nickname])",
            "@sortablelink('name', 'Name', [], ['x-data' => '{\"open\": false}'])",
            "@sortablelink('name', 'Name', [], ['@click' => 'open = true', ':class' => 'open', 'wire:click' => 'sort', 'x y' => 'z'])",
            "@sortablelink('name', 'Name', [], ['class' => new \\Illuminate\\Support\\HtmlString('btn\" data-x=\"y')])",
        ]), ['user' => (object) ['nickname' => 'Ann "the bold" <3']]);

        $this->assertStringContainsString('<a href="http://localhost?sort=name&direction=asc" title="Ann &quot;the bold&quot; <3">Name</a>', $html);
        $this->assertStringContainsString('<a href="http://localhost?sort=name&direction=asc" x-data="{&quot;open&quot;: false}">Name</a>', $html);
        $this->assertStringContainsString('<a href="http://localhost?sort=name&direction=asc" @click="open = true" :class="open" wire:click="sort">Name</a>', $html);
        $this->assertStringContainsString('<a class="btn" data-x="y" href="http://localhost?sort=name&direction=asc">Name</a>', $html);
    }


    public function testBladeDirectiveMustNotFollowAWordCharacter()
    {
        $this->assertStringContainsString('<tr> <a href=', Blade::render("<tr> @sortablelink('name')"));
        $this->assertStringContainsString('<th><a href=', Blade::render("<th>@sortablelink('name')</th>"), 'a tag right before the directive is fine');
        $this->assertStringContainsString('Sort@sortablelink', Blade::render("Sort@sortablelink('name')"), 'after a letter Blade leaves the directive as text');
    }


    public function testIconClassesFollowTheConfig()
    {
        $this->assertStringContainsString('<i class="fa fa-sort"></i>', Blade::render(" @sortablelink('name')"), 'unsorted: sortable_icon');

        $this->sortBy('name', 'asc');
        $this->assertStringContainsString('<i class="fa fa-sort-alpha-asc"></i>', Blade::render(" @sortablelink('name')"), 'name is in the alpha columns');
        $this->sortBy('price', 'desc');
        $this->assertStringContainsString('<i class="fa fa-sort-amount-desc"></i>', Blade::render(" @sortablelink('price')"));
        $this->sortBy('phone_number', 'asc');
        $this->assertStringContainsString('<i class="fa fa-sort-numeric-asc"></i>', Blade::render(" @sortablelink('phone_number')"));
        $this->sortBy('city', 'asc');
        $this->assertStringContainsString('<i class="fa fa-sort-asc"></i>', Blade::render(" @sortablelink('city')"), 'other columns: default_icon_set');

        // Font Awesome 5
        config(['columnsortable.asc_suffix' => '-up', 'columnsortable.desc_suffix' => '-down']);
        $this->sortBy('name', 'desc');
        $this->assertStringContainsString('<i class="fa fa-sort-alpha-down"></i>', Blade::render(" @sortablelink('name')"));

        // Other icon sets, for example Bootstrap Icons
        config(['columnsortable.columns' => [], 'columnsortable.default_icon_set' => 'bi bi-sort', 'columnsortable.sortable_icon' => 'bi bi-arrow-down-up']);
        $this->sortBy('name', 'asc');
        $this->assertStringContainsString('<i class="bi bi-sort-up"></i>', Blade::render(" @sortablelink('name')"));
        $this->assertStringContainsString('<i class="bi bi-arrow-down-up"></i>', Blade::render(" @sortablelink('email')"));
    }


    public function testWithoutSortableArrayTheColumnIsCheckedInTheSchema()
    {
        $this->seedTables();

        $this->sortBy('title', 'desc');
        $this->assertSame(['d', 'c', 'b', 'a'], Post::sortable()->get()->pluck('title')->all());

        $this->sortBy('missing', 'desc');
        $this->assertNull(Post::sortable()->getQuery()->orders, 'a column that does not exist is ignored');
    }


    public function testRelationSorting()
    {
        $this->seedTables();

        $this->sortBy('detail.phone_number');
        $this->assertSame(['bob', 'cid', 'ann'], $this->names((new User())->sortable()->paginate(10)));

        $this->sortBy('user.name', 'desc');
        $this->assertSame(['200', '100', '300'], UserDetail::sortable()->get()->pluck('phone_number')->all());

        $html = Blade::render(" @sortablelink('detail.phone_number', 'phone')\n @sortablelink('user.name', 'name')");
        $this->assertStringContainsString('sort=detail.phone_number&direction=asc">Phone</a>', $html);
        $this->assertStringContainsString('sort=user.name&direction=asc">Name</a>', $html, 'user.name is the current sort (desc), so its link flips to asc');
    }


    public function testRelationConditionsExample()
    {
        $this->seedTables();

        $this->sortBy('latestLogin.ip');
        $this->assertSame(['cid', 'ann', 'bob'], $this->names((new User())->sortable()->paginate(10)));

        // Ann has two logins, so a plain hasOne() lists her twice. Bob's deleted login is left out.
        $this->sortBy('login.ip');
        $this->assertSame(['cid', 'ann', 'bob', 'ann'], $this->names((new User())->sortable()->get()));

        $this->sortBy('latestLogin.ip');
        $this->assertSame(['ann', 'bob'], $this->names((new User())->sortable()->where('logins.ip', '>', '10.0.0.0')->get()));
    }


    public function testRelationConditionsNotes()
    {
        $this->seedTables();

        // An inner join leaves out the user without a login.
        config(['columnsortable.join_type' => 'join']);
        $this->sortBy('latestLogin.ip');
        $this->assertSame(['ann', 'bob'], $this->names((new User())->sortable()->get()));
        config(['columnsortable.join_type' => 'leftJoin']);

        // $this->last_ip is null for the whole list, so no login matches and every user sorts as if it had none.
        $this->sortBy('loginFromLastIp.ip');
        $this->assertSame(['ann', 'bob', 'cid'], $this->names((new User())->sortable()->orderBy('users.id')->get()));
        $this->assertStringContainsString('where "ip" is null', (new User())->sortable()->toSql());

        // The relation names the listed table: the plain table is joined, deleted login included.
        $this->sortBy('loginNotFromLastIp.ip');
        $this->assertSame(['cid', 'bob', 'ann', 'bob', 'ann'], $this->names((new User())->sortable()->get()));
    }


    public function testSoftDeletedRelatedRowsExamples()
    {
        $this->seedTables();
        $this->sortBy('login.ip');
        $withTrashed = ['cid', 'bob', 'ann', 'bob', 'ann'];

        config(['columnsortable.with_trashed_relations' => true]);
        $this->assertSame($withTrashed, $this->names((new User())->sortable()->get()));

        config(['columnsortable.with_trashed_relations' => false]);
        $this->assertSame($withTrashed, $this->names((new UserC())->sortable()->get()));
        $this->sortBy('otherLogin.ip');
        $this->assertSame(['cid', 'ann', 'bob', 'ann'], $this->names((new UserC())->sortable()->get()), 'only the listed relations');
        $this->sortBy('login.ip');
        $this->assertSame($withTrashed, $this->names((new UserD())->sortable()->get()));

        config(['columnsortable.with_trashed_relations' => true]);
        $this->assertSame(['cid', 'ann', 'bob', 'ann'], $this->names((new UserE())->sortable()->get()));

        $this->assertSame(['cid', 'bob', 'ann', 'bob', 'ann'], $this->names((new UserF())->sortable()->get()), "'login' alone");

        // latestOfMany() picks the latest login that is not deleted, whatever the settings say.
        $this->sortBy('latestLogin.ip');
        $this->assertSame(['cid', 'ann', 'bob'], $this->names((new UserD())->sortable()->get()));

        // ->withTrashed() before ->latestOfMany() picks among all logins: Bob's latest is the deleted 10.0.0.0.
        $this->sortBy('latestLoginOfAll.ip');
        $this->assertSame(['cid', 'bob', 'ann'], $this->names((new User())->sortable()->get()));
    }


    public function testCustomRelationColumnSeparator()
    {
        $this->seedTables();
        config(['columnsortable.uri_relation_column_separator' => '|']);

        $this->sortBy('detail|phone_number', 'desc');
        $this->assertSame(['ann', 'cid', 'bob'], $this->names((new User())->sortable()->get()));
    }


    private function assertCode($sort, $model, $code)
    {
        $this->sortBy($sort);
        try {
            $model->newQuery()->sortable()->get();
            $this->fail("?sort=$sort did not throw");
        } catch (ColumnSortableException $e) {
            $this->assertSame($code, $e->getCode(), "?sort=$sort");
        }
    }


    public function testRelationBuiltInAVariableIsRejected()
    {
        $this->seedTables();
        $this->assertCode('built.phone_number', new User(), 1);
    }


    public function testDynamicRelationIsRejected()
    {
        $this->seedTables();
        UserB::resolveRelationUsing('dynamic', function ($user) {
            return $user->hasOne(UserDetail::class);
        });

        $this->assertCode('dynamic.phone_number', new UserB(), 1);
    }


    public function testListingARelationInSortableRelationsAcceptsIt()
    {
        $this->seedTables();

        $this->sortBy('built.phone_number', 'desc');
        $this->assertSame(['ann', 'cid', 'bob'], $this->names(UserA::sortable()->get()));

        $this->assertCode('posts.title', new UserA(), 1);
    }


    public function testOverridingExample()
    {
        $this->seedTables();
        $this->sortBy('address');

        $users = (new User())->sortable()->paginate(10);

        $this->assertSame(['bob', 'cid', 'ann'], $this->names($users));
        $this->assertSame([2, 3, 1], array_map('intval', $this->rows($users)->pluck('id')->all()), 'select(users.*) keeps the users ids');
    }


    public function testAliasingExample()
    {
        $this->seedTables();
        $user = new User();

        $users = $user->select(['name as nick_name'])->sortable(['nick_name' => 'desc'])->paginate(10);

        $this->assertSame(['cid', 'bob', 'ann'], $this->rows($users)->pluck('nick_name')->all());
        $this->assertStringContainsString('sort=nick_name&direction=asc">Nick</a>', Blade::render(" @sortablelink('nick_name', 'nick')"));
    }


    public function testWithCountExample()
    {
        $this->seedTables();
        $user = new User();

        $this->sortBy('posts_count', 'desc');
        $users = $user->withCount('posts')->sortable()->paginate(10);
        $this->assertSame(['ann', 'bob', 'cid'], $this->names($users));
        $this->assertSame([3, 1, 0], array_map('intval', $this->rows($users)->pluck('posts_count')->all()));

        $this->sortBy('detail.phone_number');
        $users = (new User())->withCount('posts')->sortable()->paginate(10);
        $this->assertSame(['bob', 'cid', 'ann'], $this->names($users));
        $this->assertSame([1, 0, 3], array_map('intval', $this->rows($users)->pluck('posts_count')->all()), 'relation sort keeps posts_count');

        $this->assertStringContainsString('sort=posts_count&direction=asc">Posts</a>', Blade::render(" @sortablelink('posts_count', 'Posts')"));
    }


    public function testExceptionCodes()
    {
        $this->seedTables();

        foreach (['detail..phone_number' => 0, 'nope.column' => 1, 'posts.title' => 2] as $sort => $code) {
            $this->sortBy($sort);
            try {
                (new User())->sortable()->get();
                $this->fail("?sort=$sort did not throw");
            } catch (ColumnSortableException $e) {
                $this->assertSame($code, $e->getCode(), "?sort=$sort");
            }
        }
    }


    public function testCatchExampleWorksWithAValidSort()
    {
        $this->seedTables();
        $user = new User();

        try {
            $users = $user->with('detail')->sortable(['detail.phone_number'])->paginate(5);
        } catch (ColumnSortableException $e) {
            $this->fail($e->getMessage());
        }

        $this->assertSame(['bob', 'cid', 'ann'], $this->names($users));
        $this->assertSame('100', $users->first()->detail->phone_number);
    }
}


/**
 * README "Usage" and relation examples. Same table and foreign key names as the README's User model.
 */
class User extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'users';

    public $sortable = ['id', 'name', 'email', 'created_at', 'updated_at'];

    public $sortableAs = ['nick_name', 'posts_count'];


    public function getForeignKey()
    {
        return 'user_id';
    }


    /**
     * Get the user_detail record associated with the user.
     */
    public function detail(): HasOne
    {
        return $this->hasOne(UserDetail::class);
    }


    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }


    public function login(): HasOne
    {
        return $this->hasOne(Login::class);
    }


    public function latestLogin(): HasOne
    {
        return $this->hasOne(Login::class)->latestOfMany();
    }


    public function otherLogin(): HasOne
    {
        return $this->hasOne(Login::class);
    }


    public function latestLoginOfAll(): HasOne
    {
        return $this->hasOne(Login::class)->withTrashed()->latestOfMany();
    }


    public function loginFromLastIp(): HasOne
    {
        return $this->hasOne(Login::class)->where('ip', $this->last_ip);
    }


    public function loginNotFromLastIp(): HasOne
    {
        return $this->hasOne(Login::class)->whereColumn('logins.ip', '!=', 'users.last_ip');
    }


    public function built()
    {
        $relation = $this->hasOne(UserDetail::class);

        return $relation;
    }


    public function addressSortable($query, $direction)
    {
        return $query->join('user_details', 'users.id', '=', 'user_details.user_id')
                     ->orderBy('address', $direction)
                     ->select('users.*');
    }
}


/**
 * Builds the relation in a variable first, so it does not count as a relation unless listed in $sortableRelations.
 */
class UserA extends User
{

    public $sortableRelations = ['detail', 'built'];
}


/**
 * Only for resolveRelationUsing(), which registers the relation on this class for the rest of the run.
 */
class UserB extends User
{
}


class UserC extends User
{

    public $sortableWithTrashed = ['login'];
}


class UserD extends User
{

    public $sortableWithTrashed = true;
}


class UserE extends User
{

    public $sortableWithTrashed = false;
}


class UserF extends User
{

    public $sortableWithTrashed = 'login';
}


class Login extends Model
{

    use SoftDeletes;

    protected $table = 'logins';
}


class UserDetail extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'user_details';

    public $timestamps = false;

    public $sortable = ['address', 'phone_number'];


    /**
     * Get the user that owns the phone.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}


/**
 * No $sortable array: the package checks the column with Schema::hasColumn().
 */
class Post extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'posts';

    public $timestamps = false;
}
