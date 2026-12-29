<?php

namespace Kyslik\ColumnSortable\Tests\SortableNonStringSort;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Kyslik\ColumnSortable\Sortable;

/**
 * A JSON body can send a sort that is not a string, such as true or a number. It is used as the string a URL would
 * hold: true sorts like ?sort=1.
 */
class SortableNonStringSortTest extends \Orchestra\Testbench\TestCase
{

    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'nonstringsort');
        $app['config']->set('database.connections.nonstringsort', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }


    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->integer('2024')->default(0);
        });
    }


    public static function unknownSorts(): array
    {
        $cases = [];
        foreach (['$sortable' => User::class, '$sortableAs' => UserA::class, 'table columns' => UserB::class] as $name => $model) {
            foreach (['true' => true, '1' => 1, '1.0' => 1.0, '-1' => -1, '"1"' => '1'] as $label => $sort) {
                $cases[$label.' with '.$name] = [$model, $sort];
            }
        }

        return $cases;
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('unknownSorts')]
    public function testSortThatNamesNoColumnLeavesTheQueryUnsorted(string $model, $sort)
    {
        Request::replace(['sort' => $sort, 'direction' => 'asc']);

        $query = $model::sortable(['name' => 'desc']);

        $this->assertSame('select * from "users"', $query->toSql());
        $this->assertCount(0, $query->get());
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('unknownSorts')]
    public function testSortThatNamesNoColumnFallsBackToTheDefaultWithTheOption(string $model, $sort)
    {
        config(['columnsortable.default_for_unknown_column' => true]);
        Request::replace(['sort' => $sort, 'direction' => 'asc']);

        $this->assertSame('select * from "users" order by "users"."id" desc', $model::sortable(['id' => 'desc'])->toSql());
    }


    public function testNumberThatNamesAColumnSorts()
    {
        Request::replace(['sort' => 2024, 'direction' => 'asc']);

        $this->assertSame('select * from "users" order by "users"."2024" asc', User::sortable()->toSql());
        $this->assertSame('select * from "users" order by "users"."2024" asc', UserB::sortable()->toSql());
    }


    public function testStringableSorts()
    {
        Request::replace(['sort' => Str::of('name'), 'direction' => 'asc']);

        $this->assertSame('select * from "users" order by "users"."name" asc', User::sortable()->toSql());
        $this->assertSame('select * from "users" order by "name" asc', UserA::sortable()->toSql());
        $this->assertSame('select * from "users" order by "users"."name" asc', UserB::sortable()->toSql());
    }


    public function testJsonRequest()
    {
        Route::post('/users', fn () => User::sortable()->get());

        $this->postJson('/users', ['sort' => true, 'direction' => 'asc'])->assertOk()->assertExactJson([]);
    }
}


class User extends Model
{

    use Sortable;

    protected $table = 'users';

    public $sortable = ['id', 'name', '2024'];
}


class UserA extends Model
{

    use Sortable;

    protected $table = 'users';

    public $sortable = ['id'];

    public $sortableAs = ['name'];
}


class UserB extends Model
{

    use Sortable;

    protected $table = 'users';
}
