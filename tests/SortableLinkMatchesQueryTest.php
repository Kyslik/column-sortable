<?php

namespace Kyslik\ColumnSortable\Tests\SortableLinkMatchesQuery;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Kyslik\ColumnSortable\Sortable;
use Kyslik\ColumnSortable\SortableLink;

/**
 * The link's icon, anchor classes and next direction must say what the query does: the column is sorted, and in which
 * direction, exactly when the query sorts by it.
 */
class SortableLinkMatchesQueryTest extends \Orchestra\Testbench\TestCase
{

    private const UNSORTED = ['', 'fa fa-sort', 'asc'];

    private const ASC = [' class="active dir-asc"', 'fa fa-sort-alpha-asc', 'desc'];

    private const DESC = [' class="active dir-desc"', 'fa fa-sort-alpha-desc', 'asc'];


    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'linkquery');
        $app['config']->set('database.connections.linkquery', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('columnsortable.active_anchor_class', 'active');
        $app['config']->set('columnsortable.direction_anchor_class_prefix', 'dir');
    }


    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('lq_users', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->string('email');
        });
    }


    private static function link(array $state): string
    {
        [$class, $icon, $next] = $state;

        return '<a'.$class.' href="http://localhost?sort=name&direction='.$next.'">Name</a> <i class="'.$icon.'"></i>';
    }


    /**
     * The query, then the link, both for the same request.
     */
    private function queryAndLink(array $request): array
    {
        Request::replace($request);
        $sql = User::sortable()->toSql();
        Request::replace($request);

        return [$sql, SortableLink::render(['name'])];
    }


    public static function requests(): array
    {
        return [
            'no sort' => [[], '', self::UNSORTED],
            'asc' => [['sort' => 'name', 'direction' => 'asc'], ' order by "lq_users"."name" asc', self::ASC],
            'desc' => [['sort' => 'name', 'direction' => 'desc'], ' order by "lq_users"."name" desc', self::DESC],
            'another column' => [['sort' => 'email', 'direction' => 'asc'], ' order by "lq_users"."email" asc', self::UNSORTED],
            'Stringable sort' => [['sort' => Str::of('name'), 'direction' => 'desc'], ' order by "lq_users"."name" desc', self::DESC],
            // Not sorted: the query needs both parameters, so the link gets no active or direction class.
            'sort without direction' => [['sort' => 'name'], '', self::UNSORTED],
            'empty direction' => [['sort' => 'name', 'direction' => ''], '', self::UNSORTED],
            'direction is a list' => [['sort' => 'name', 'direction' => ['desc']], '', self::UNSORTED],
            // Sorted in any letter case, like lowercase.
            'ASC' => [['sort' => 'name', 'direction' => 'ASC'], ' order by "lq_users"."name" asc', self::ASC],
            'DESC' => [['sort' => 'name', 'direction' => 'DESC'], ' order by "lq_users"."name" desc', self::DESC],
            'Desc' => [['sort' => 'name', 'direction' => 'Desc'], ' order by "lq_users"."name" desc', self::DESC],
            // Sorted in default_direction, which the query uses for a direction it doesn't know.
            'unknown direction' => [['sort' => 'name', 'direction' => 'up'], ' order by "lq_users"."name" asc', self::ASC],
            'true from a JSON body' => [['sort' => 'name', 'direction' => true], ' order by "lq_users"."name" asc', self::ASC],
            'Stringable direction' => [['sort' => 'name', 'direction' => Str::of('desc')], ' order by "lq_users"."name" desc', self::DESC],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('requests')]
    public function testLinkAgreesWithTheQuery(array $request, string $orderBy, array $link)
    {
        $this->assertSame(['select * from "lq_users"'.$orderBy, self::link($link)], $this->queryAndLink($request));
    }


    public static function defaultDirections(): array
    {
        return [
            'desc' => ['desc'],
            'uppercase DESC' => ['DESC'],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('defaultDirections')]
    public function testUnknownDirectionFollowsTheConfiguredDefaultDirection(string $defaultDirection)
    {
        config(['columnsortable.default_direction' => $defaultDirection]);

        $this->assertSame(
            ['select * from "lq_users" order by "lq_users"."name" desc', self::link(self::DESC)],
            $this->queryAndLink(['sort' => 'name', 'direction' => 'up'])
        );
    }


    public function testUnsortedLinkUsesTheUnsortedDefaultDirection()
    {
        config(['columnsortable.default_direction_unsorted' => 'desc']);

        $this->assertSame(
            ['select * from "lq_users"', self::link(['', 'fa fa-sort', 'desc'])],
            $this->queryAndLink([])
        );
    }


    public function testDefaultSortCopiedIntoTheRequestShowsOnTheLink()
    {
        Request::replace([]);

        $this->assertSame('select * from "lq_users" order by "lq_users"."name" desc', User::sortable(['name' => 'desc'])->toSql());
        $this->assertSame(self::link(self::DESC), SortableLink::render(['name']));
    }


    public static function defaultsWithAnEmptyDirection(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'spaces' => ['  '],
        ];
    }


    /**
     * The query sorts in default_direction, so that is the direction copied into the request for the link to show.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('defaultsWithAnEmptyDirection')]
    public function testDefaultWithAnEmptyDirectionCopiesTheDirectionTheQueryUses($direction)
    {
        Request::replace([]);

        $this->assertSame('select * from "lq_users" order by "lq_users"."name" asc', User::sortable(['name' => $direction])->toSql());
        $this->assertSame(['sort' => 'name', 'direction' => 'asc'], request()->only(['sort', 'direction']));
        $this->assertSame(self::link(self::ASC), SortableLink::render(['name']));
    }


    public function testUppercaseDefaultShowsOnTheLink()
    {
        Request::replace([]);

        $this->assertSame('select * from "lq_users" order by "lq_users"."name" desc', User::sortable(['name' => 'DESC'])->toSql());
        $this->assertSame(self::link(self::DESC), SortableLink::render(['name']));
    }


    /**
     * default_first_column applies when the request has no direction, and the link follows the merged request.
     */
    public function testFirstColumnDefaultShowsOnTheLink()
    {
        config(['columnsortable.default_first_column' => true]);
        Request::replace(['sort' => 'name']);

        $this->assertSame('select * from "lq_users" order by "lq_users"."id" asc', User::sortable()->toSql());
        $this->assertSame(self::link(self::UNSORTED), SortableLink::render(['name']));
        $this->assertSame(
            '<a class="active dir-asc" href="http://localhost?sort=id&direction=desc">Id</a> <i class="fa fa-sort-numeric-asc"></i>',
            SortableLink::render(['id'])
        );
    }


    /**
     * The sort is compared as a string: a JSON true is not equal to every column name, as it is with ==.
     */
    public function testBooleanSortDoesNotMarkEveryColumnAsSorted()
    {
        Request::replace(['sort' => true, 'direction' => 'asc']);

        $this->assertSame(self::link(self::UNSORTED), SortableLink::render(['name']));
    }


    /**
     * "0" is filled but empty(), so the query is not sorted.
     */
    public function testZeroSortIsNotShownAsSorted()
    {
        Request::replace(['sort' => '0', 'direction' => 'asc']);

        $this->assertSame('select * from "lq_users"', User::sortable()->toSql());
        $this->assertSame('<a href="http://localhost?sort=0&direction=asc">0</a> <i class="fa fa-sort"></i>', SortableLink::render(['0']));
    }


    public function testStringableColumnInTheTemplateMatches()
    {
        Request::replace(['sort' => 'name', 'direction' => 'desc']);

        $this->assertStringStartsWith('<a class="active dir-desc" ', SortableLink::render([Str::of('name')]));
    }


    public static function urls(): array
    {
        return [
            'asc' => [['sort' => 'name', 'direction' => 'asc'], 'desc'],
            'desc' => [['sort' => 'name', 'direction' => 'desc'], 'asc'],
            'no direction' => [['sort' => 'name'], 'asc'],
            'ASC' => [['sort' => 'name', 'direction' => 'ASC'], 'desc'],
            'unknown direction' => [['sort' => 'name', 'direction' => 'up'], 'desc'],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('urls')]
    public function testUrlTogglesLikeTheLink(array $request, string $next)
    {
        Request::replace($request);

        $this->assertSame('http://localhost?sort=name&direction='.$next, SortableLink::url(['name']));
    }


    public static function directions(): array
    {
        return [
            'desc' => ['desc'],
            'DESC' => ['DESC'],
        ];
    }


    /**
     * The other link forms, with a direction in lowercase and in uppercase.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('directions')]
    public function testFixedDirectionWinsAndTheClassesShowTheCurrentSort(string $direction)
    {
        Request::replace(['sort' => 'name', 'direction' => $direction]);

        $this->assertSame(
            '<a class="active dir-desc" href="http://localhost?sort=name&direction=desc">Name</a> <i class="fa fa-sort-alpha-desc"></i>',
            SortableLink::render(['name', null, ['direction' => 'desc']])
        );
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('directions')]
    public function testCustomClassFollowsTheActiveClasses(string $direction)
    {
        Request::replace(['sort' => 'name', 'direction' => $direction]);

        $this->assertSame(
            '<a class="active dir-desc btn" href="http://localhost?sort=name&direction=asc">Name</a> <i class="fa fa-sort-alpha-desc"></i>',
            SortableLink::render(['name', null, [], ['class' => 'btn']])
        );
    }


    public function testCustomClassStaysAloneWithoutADirection()
    {
        Request::replace(['sort' => 'name']);

        $this->assertSame(
            '<a class="btn" href="http://localhost?sort=name&direction=asc">Name</a> <i class="fa fa-sort"></i>',
            SortableLink::render(['name', null, [], ['class' => 'btn']])
        );
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('directions')]
    public function testRelationColumn(string $direction)
    {
        Request::replace(['sort' => 'profile.name', 'direction' => $direction]);

        $this->assertSame(
            '<a class="active dir-desc" href="http://localhost?sort=profile.name&direction=asc">Name</a> <i class="fa fa-sort-alpha-desc"></i>',
            SortableLink::render(['profile.name'])
        );
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('directions')]
    public function testClickableIcon(string $direction)
    {
        config(['columnsortable.clickable_icon' => true]);
        Request::replace(['sort' => 'name', 'direction' => $direction]);

        $this->assertSame(
            '<a class="active dir-desc" href="http://localhost?sort=name&direction=asc">Name <i class="fa fa-sort-alpha-desc"></i></a>',
            SortableLink::render(['name'])
        );
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('directions')]
    public function testBladeDirectives(string $direction)
    {
        Request::replace(['sort' => 'name', 'direction' => $direction]);

        $this->assertSame(
            '<a class="active dir-desc" href="http://localhost?sort=name&direction=asc">Name</a> <i class="fa fa-sort-alpha-desc"></i>'
            .' http://localhost?sort=name&amp;direction=asc',
            Blade::render("@sortablelink('name') @sortableurl('name')")
        );
    }
}


class User extends Model
{
    use Sortable;

    protected $table = 'lq_users';

    public $sortable = ['id', 'name', 'email'];
}
