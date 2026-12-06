<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Kyslik\ColumnSortable\Sortable;
use Kyslik\ColumnSortable\SortableLink;

/**
 * Anyone can turn sort or direction into an array by editing the URL (?sort[]=name). Such a request must be treated
 * like one without that parameter, not end in a TypeError (HTTP 500).
 */
class SortableArrayInputTest extends \Orchestra\Testbench\TestCase
{

    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'arrayinput');
        $app['config']->set('database.connections.arrayinput', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }


    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('ai_users', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->string('email');
        });
    }


    public static function arrayRequests(): array
    {
        return [
            'direction is a list' => [['sort' => 'name', 'direction' => ['asc']]],
            'direction is a map' => [['sort' => 'name', 'direction' => ['a' => 'desc']]],
            'sort is a list' => [['sort' => ['name'], 'direction' => 'asc']],
            'sort is a nested map' => [['sort' => ['a' => ['b' => 'name']], 'direction' => 'asc']],
            'sort is a list with a relation column' => [['sort' => ['profile.name'], 'direction' => 'asc']],
            'both are lists' => [['sort' => ['name'], 'direction' => ['desc']]],
            'sort is a list holding an empty list' => [['sort' => [[]], 'direction' => 'asc']],
            'sort is a list holding "0"' => [['sort' => ['0'], 'direction' => 'asc']],
            'sort lists two columns' => [['sort' => ['name', 'email'], 'direction' => 'asc']],
            'direction is a list holding an empty string' => [['sort' => 'name', 'direction' => ['']]],
            'direction lists two directions' => [['sort' => 'name', 'direction' => ['asc', 'desc']]],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('arrayRequests')]
    public function testArrayParameterWithoutDefaultLeavesTheQueryUnsorted(array $request)
    {
        Request::replace($request);

        $this->assertSame('select * from "ai_users"', AiUser::sortable()->toSql());
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('arrayRequests')]
    public function testArrayParameterFallsBackToTheDefaultSort(array $request)
    {
        Request::replace($request);

        $this->assertSame('select * from "ai_users" order by "ai_users"."email" desc', AiUser::sortable(['email' => 'desc'])->toSql());
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('arrayRequests')]
    public function testArrayParameterFallsBackToTheFirstSortableColumn(array $request)
    {
        config(['columnsortable.default_first_column' => true]);
        Request::replace($request);

        $this->assertSame('select * from "ai_users" order by "ai_users"."id" asc', AiUser::sortable()->toSql());
    }


    /**
     * The link side never threw. The active and direction classes with an invalid direction are issue #41.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('arrayRequests')]
    public function testArrayParameterRendersAnUnsortedLink(array $request)
    {
        Request::replace($request);

        $this->assertSame(
            '<a href="http://localhost?sort=name&direction=asc">Name</a> <i class="fa fa-sort"></i>',
            SortableLink::render(['name'])
        );
    }


    public function testDefaultSortReplacesTheArrayInTheRequest()
    {
        Request::replace(['sort' => ['name'], 'direction' => 'asc']);

        AiUser::sortable(['email' => 'desc'])->toSql();

        $this->assertSame(['sort' => 'email', 'direction' => 'desc'], request()->only(['sort', 'direction']));
    }


    public function testArrayDirectionInTheDefaultUsesTheDefaultDirection()
    {
        Request::replace([]);

        $this->assertSame('select * from "ai_users" order by "ai_users"."email" asc', AiUser::sortable(['email' => ['desc']])->toSql());
    }


    public static function scalarDirections(): array
    {
        return [
            'uppercase' => ['DESC', 'desc'],
            'true from a JSON body' => [true, 'asc'],
            'number from a JSON body' => [1, 'asc'],
            'unknown word' => ['up', 'asc'],
        ];
    }


    /**
     * Only arrays are rejected. Other values from a JSON body work as they always have.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('scalarDirections')]
    public function testNonArrayDirectionWorksAsBefore($direction, string $expected)
    {
        Request::replace(['sort' => 'name', 'direction' => $direction]);

        $this->assertSame('select * from "ai_users" order by "ai_users"."name" '.$expected, AiUser::sortable()->toSql());
    }


    public function testNullDirectionInTheDefaultUsesTheDefaultDirectionWithoutADeprecation()
    {
        Request::replace([]);

        $deprecations = [];
        set_error_handler(function ($level, $message) use (&$deprecations) {
            $deprecations[] = $message;

            return true;
        }, E_DEPRECATED);

        try {
            $sql = AiUser::sortable(['email' => null])->toSql();
        } finally {
            restore_error_handler();
        }

        $this->assertSame('select * from "ai_users" order by "ai_users"."email" asc', $sql);
        $this->assertSame([], $deprecations);
    }


    public function testStringableDirectionInTheDefaultWorksAsBefore()
    {
        Request::replace([]);

        $this->assertSame('select * from "ai_users" order by "ai_users"."email" desc', AiUser::sortable(['email' => Str::of('desc')])->toSql());
    }


    public function testStringableDirectionInTheRequestWorksAsBefore()
    {
        Request::replace(['sort' => 'name', 'direction' => Str::of('desc')]);

        $this->assertSame('select * from "ai_users" order by "ai_users"."name" desc', AiUser::sortable(['email' => 'asc'])->toSql());
    }


    public static function arraysThatNeverThrew(): array
    {
        return [
            'sort is an empty list' => [['sort' => [], 'direction' => 'desc']],
            'both are empty lists' => [['sort' => [], 'direction' => []]],
            'sort is "0" and direction a list' => [['sort' => '0', 'direction' => ['desc']]],
            'sort is 0 and direction a list' => [['sort' => 0, 'direction' => ['desc']]],
            'sort is false and direction an empty list' => [['sort' => false, 'direction' => []]],
            'sort is "0" and direction a string' => [['sort' => '0', 'direction' => 'asc']],
        ];
    }


    /**
     * An empty sort never reached the code that threw: the query stayed unsorted and the default was not applied.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('arraysThatNeverThrew')]
    public function testEmptySortNextToAnArrayStaysUnsortedAsBefore(array $request)
    {
        Request::replace($request);

        $this->assertSame('select * from "ai_users"', AiUser::sortable(['email' => 'desc'])->toSql());
        $this->assertSame($request, request()->only(['sort', 'direction']));
    }


    public static function columnSeparators(): array
    {
        return [
            'empty separator' => [''],
            'comma separator' => [','],
        ];
    }


    /**
     * The array check comes before the column is split on the separator, so the separator makes no difference.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('columnSeparators')]
    public function testArraySortFallsBackToTheDefaultWithAnyColumnSeparator(string $separator)
    {
        config(['columnsortable.uri_relation_column_separator' => $separator]);
        Request::replace(['sort' => ['name'], 'direction' => 'asc']);

        $this->assertSame('select * from "ai_users" order by "ai_users"."email" desc', AiUser::sortable(['email' => 'desc'])->toSql());
    }


    public function testCommaSeparatorStillSortsByAPlainString()
    {
        config(['columnsortable.uri_relation_column_separator' => ',']);
        Request::replace(['sort' => 'name', 'direction' => 'desc']);

        $this->assertSame('select * from "ai_users" order by "ai_users"."name" desc', AiUser::sortable()->toSql());
    }


    public function testArrayRequestUsesAnUppercaseDefaultDirectionFromTheConfig()
    {
        config(['columnsortable.default_direction' => 'DESC', 'columnsortable.default_first_column' => true]);
        Request::replace(['sort' => 'name', 'direction' => ['asc']]);

        $this->assertSame('select * from "ai_users" order by "ai_users"."id" desc', AiUser::sortable()->toSql());
    }


    public function testArrayDirectionInTheDefaultUsesAnUppercaseDefaultDirectionFromTheConfig()
    {
        config(['columnsortable.default_direction' => 'DESC']);
        Request::replace([]);

        $this->assertSame('select * from "ai_users" order by "ai_users"."email" desc', AiUser::sortable(['email' => ['asc']])->toSql());
    }


    /**
     * Pinned as it is, not a choice made here: the query uses the default direction, but the default is copied into
     * the request unchanged. Master threw a TypeError on this call.
     */
    public function testArrayDirectionInTheDefaultIsCopiedIntoTheRequestAsGiven()
    {
        Request::replace([]);

        AiUser::sortable(['email' => ['desc']])->toSql();

        $this->assertSame(['sort' => 'email', 'direction' => ['desc']], request()->only(['sort', 'direction']));
    }


    public static function httpRequests(): array
    {
        $default = 'select * from "ai_users" order by "ai_users"."email" desc';

        return [
            'query string with ?sort[]=' => ['GET', '/ai-users?sort[]=name&direction=asc', [], $default],
            'query string with ?direction[]=' => ['GET', '/ai-users?sort=name&direction[]=asc', [], $default],
            'query string with a nested sort' => ['GET', '/ai-users?sort[a][b]=name&direction=asc', [], $default],
            'query string with both as lists' => ['GET', '/ai-users?sort[]=name&direction[]=desc', [], $default],
            'JSON body with a list as sort' => ['POST', '/ai-users', ['sort' => ['name'], 'direction' => 'asc'], $default],
            'JSON body with a list as direction' => ['POST', '/ai-users', ['sort' => 'name', 'direction' => ['asc']], $default],
            'plain query string' => ['GET', '/ai-users?sort=name&direction=asc', [], 'select * from "ai_users" order by "ai_users"."name" asc'],
            'plain JSON body' => ['POST', '/ai-users', ['sort' => 'name', 'direction' => 'asc'], 'select * from "ai_users" order by "ai_users"."name" asc'],
        ];
    }


    /**
     * The same requests sent through the HTTP kernel, as a visitor editing the URL or a JSON client would send them.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('httpRequests')]
    public function testHttpRequest(string $method, string $uri, array $json, string $expected)
    {
        Route::match(['GET', 'POST'], '/ai-users', fn () => AiUser::sortable(['email' => 'desc'])->toSql());

        $response = $this->json($method, $uri, $json);

        $response->assertOk();
        $this->assertSame($expected, $response->getContent());
    }


    public function testStringParametersStillSort()
    {
        Request::replace(['sort' => 'name', 'direction' => 'desc']);

        $this->assertSame('select * from "ai_users" order by "ai_users"."name" desc', AiUser::sortable(['email' => 'asc'])->toSql());
    }
}


class AiUser extends Model
{
    use Sortable;

    protected $table = 'ai_users';

    public $sortable = ['id', 'name', 'email'];
}
