<?php

namespace Kyslik\ColumnSortable\Tests\SortableLink;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\HtmlString;
use Kyslik\ColumnSortable\SortableLink;

/**
 * Class SortableLinkTest
 */
class SortableLinkTest extends \Orchestra\Testbench\TestCase
{

    /**
     * Compatibility for older Testbench/Laravel combinations that access this static property.
     *
     * @var \Illuminate\Testing\TestResponse|null
     */
    public static $latestResponse;

    public function testQueryStringParameterWithBooleanStaysInLink()
    {
        $parameters = ['key' => 0, 'another-key' => null, 'another-one' => 1];
        Request::replace($parameters);

        $link     = SortableLink::render(['column']);
        $expected = http_build_query($parameters);

        $this->assertStringContainsString($expected, $link);
    }


    public function testQueryStringCanHoldArray()
    {
        $parameters = ['key' => ['part1', 'part2'], 'another-one' => 1];
        Request::replace($parameters);

        $link     = SortableLink::render(['column']);
        $expected = http_build_query($parameters);

        $this->assertStringContainsString($expected, $link);
    }


    public function testQueryStringKeepsPlainObjectLikeArray()
    {
        // https://github.com/Kyslik/column-sortable/issues/225: strlen() on an object threw a TypeError. A JSON bag set
        // by the app is the way a plain object reaches the request: InputBag rejects objects that are not Stringable.
        $request = request();
        $request->headers->set('Content-Type', 'application/json');
        $request->setJson(new \Symfony\Component\HttpFoundation\ParameterBag([
            'filter' => (object) ['status' => 'open'], 'empty' => new \stdClass(), 'date' => new \DateTime('2026-01-01'), 'another-one' => 1,
        ]));

        $link = SortableLink::render(['column']);

        $this->assertStringContainsString('href="http://localhost?'.http_build_query(['filter' => ['status' => 'open'], 'another-one' => 1]).'&sort=column&direction=asc"', $link);
    }


    public function testQueryStringKeepsStringableAsStringAndDropsFiles()
    {
        Request::merge(['name' => new \Illuminate\Support\HtmlString('ann'), 'another-one' => 1]);
        request()->files->set('upload', \Illuminate\Http\UploadedFile::fake()->create('report.pdf'));

        $link = SortableLink::render(['column']);

        $this->assertStringContainsString('href="http://localhost?name=ann&another-one=1&sort=column&direction=asc"', $link);
    }


    public function testInjectTitleInQueryStrings()
    {
        Config::set('columnsortable.inject_title_as', 'title');
        SortableLink::render(['column', 'ColumnTitle']);

        $expected = ['title' => 'ColumnTitle'];
        $this->assertEquals($expected, Request::all());
    }


    public function testInjectTitleInQueryStringsIsOff()
    {
        Config::set('columnsortable.inject_title_as', null);
        SortableLink::render(['column', 'ColumnTitle']);

        $this->assertEquals([], Request::all());
    }

    public function testGeneratingAnchorAttributes()
    {
        $link = SortableLink::render(['column', 'ColumnTitle', ['a' => 'b'], ['c' => 'd']]);

        $this->assertSame('<a href="http://localhost?a=b&sort=column&direction=asc" c="d">ColumnTitle</a><i class=""></i>', $link);
    }


    public function testCurrentQueryStringWinsOverDefaultParametersByDefault()
    {
        Request::replace(['tab' => '1', 'search' => 'ann']);

        $link = SortableLink::render(['name', 'Name', ['tab' => '2', 'filter' => 'active']]);

        $this->assertStringContainsString('href="http://localhost?tab=1&filter=active&search=ann&sort=name&direction=asc"', $link);
    }


    public function testCurrentQueryStringWinsWhenOverrideIsOff()
    {
        Config::set('columnsortable.override_query_string', false);
        Request::replace(['tab' => '1']);

        $link = SortableLink::render(['name', 'Name', ['tab' => '2']]);

        $this->assertStringContainsString('href="http://localhost?tab=1&sort=name&direction=asc"', $link);
    }


    public function testDefaultParametersWinWhenOverrideIsOn()
    {
        Config::set('columnsortable.override_query_string', true);
        Request::replace(['tab' => '1', 'search' => 'ann']);

        $link = SortableLink::render(['name', 'Name', ['tab' => '2', 'filter' => 'active']]);

        $this->assertStringContainsString('href="http://localhost?tab=2&search=ann&filter=active&sort=name&direction=asc"', $link);
    }


    public function testTwoTablesOnOnePageLinkToTheirOwnTabWhenOverrideIsOn()
    {
        // https://github.com/Kyslik/column-sortable/issues/144 and #206: each table's links must carry its own tab.
        Config::set('columnsortable.override_query_string', true);
        Request::replace(['tab' => 'users', 'sort' => 'name', 'direction' => 'asc']);

        $users  = SortableLink::render(['name', 'Name', ['tab' => 'users']]);
        $orders = SortableLink::render(['total', 'Total', ['tab' => 'orders']]);

        $this->assertStringContainsString('href="http://localhost?tab=users&sort=name&direction=desc"', $users);
        $this->assertStringContainsString('href="http://localhost?tab=orders&sort=total&direction=asc"', $orders);
    }


    public function testNullDefaultParameterDropsCurrentValueWhenOverrideIsOn()
    {
        Config::set('columnsortable.override_query_string', true);
        Request::replace(['tab' => '1', 'search' => 'ann']);

        $link = SortableLink::render(['name', 'Name', ['search' => null]]);

        $this->assertStringContainsString('href="http://localhost?tab=1&sort=name&direction=asc"', $link);
    }


    public function testSortCannotBeOverriddenNorDirectionWithAnInvalidValueWhenOverrideIsOn()
    {
        Config::set('columnsortable.override_query_string', true);

        $link = SortableLink::render(['name', 'Name', ['sort' => 'other', 'direction' => 'sideways']]);

        $this->assertStringContainsString('href="http://localhost?sort=name&direction=asc"', $link);
    }

    public function testFixedDirectionLinksDoNotToggle()
    {
        // https://github.com/Kyslik/column-sortable/issues/187: separate A-Z and Z-A links.
        Request::replace(['sort' => 'tag', 'direction' => 'asc']);

        $ascending  = SortableLink::render(['tag', 'A-Z', ['direction' => 'asc']]);
        $descending = SortableLink::render(['tag', 'Z-A', ['direction' => 'desc']]);

        $this->assertStringContainsString('href="http://localhost?sort=tag&direction=asc"', $ascending);
        $this->assertStringContainsString('href="http://localhost?sort=tag&direction=desc"', $descending);
    }


    public function testFixedDirectionWinsOverDefaultDirectionUnsorted()
    {
        Config::set('columnsortable.default_direction_unsorted', 'asc');

        $link = SortableLink::render(['created_at', 'Date', ['direction' => 'desc']]);

        $this->assertStringContainsString('href="http://localhost?sort=created_at&direction=desc"', $link);
    }


    public function testFixedDirectionLinkIconShowsCurrentState()
    {
        Config::set('columnsortable.default_icon_set', 'fa fa-sort');
        Config::set('columnsortable.sortable_icon', 'fa fa-sort');
        Request::replace(['sort' => 'tag', 'direction' => 'desc']);

        $sorted   = SortableLink::render(['tag', 'A-Z', ['direction' => 'asc']]);
        $unsorted = SortableLink::render(['name', 'Name', ['direction' => 'desc']]);

        $this->assertStringContainsString('<i class="fa fa-sort-desc"></i>', $sorted);
        $this->assertStringContainsString('<i class="fa fa-sort"></i>', $unsorted);
    }


    public function testInvalidFixedDirectionIsIgnored()
    {
        Request::replace(['sort' => 'tag', 'direction' => 'asc']);

        foreach (['ASC', 'up', '', true, 1, ['desc']] as $direction) {
            $link = SortableLink::render(['tag', 'Tag', ['direction' => $direction]]);

            $this->assertStringContainsString('href="http://localhost?sort=tag&direction=desc"', $link);
        }
    }


    public function testFixedDirectionKeepsOtherParametersAndComesLast()
    {
        Request::replace(['search' => 'ann']);

        $link = SortableLink::render(['tag', 'Z-A', ['direction' => 'desc', 'filter' => 'active']]);

        $this->assertStringContainsString('href="http://localhost?filter=active&search=ann&sort=tag&direction=desc"', $link);
    }


    public function testFirstClickDirectionPerColumnThenToggles()
    {
        // https://github.com/Kyslik/column-sortable/issues/203: fix the direction only while the column is unsorted.
        $render = function () {
            return SortableLink::render(['created_at', 'Date', request('sort') === 'created_at' ? [] : ['direction' => 'desc']]);
        };

        $this->assertStringContainsString('href="http://localhost?sort=created_at&direction=desc"', $render());

        Request::replace(['sort' => 'created_at', 'direction' => 'desc']);
        $this->assertStringContainsString('href="http://localhost?sort=created_at&direction=asc"', $render());
    }


    public function testUrlReturnsTheSortUrl()
    {
        $this->assertSame('http://localhost?sort=name&direction=asc', SortableLink::url(['name']));
    }


    public function testUrlTogglesLikeTheLink()
    {
        Request::replace(['sort' => 'name', 'direction' => 'asc']);

        $this->assertSame('http://localhost?sort=name&direction=desc', SortableLink::url(['name']));
    }


    public function testUrlKeepsTheQueryStringAndAddsQueryParameters()
    {
        Request::replace(['search' => 'ann', 'page' => '3']);

        $this->assertSame('http://localhost?filter=active&search=ann&sort=name&direction=asc', SortableLink::url(['name', ['filter' => 'active']]));
    }


    public function testUrlWithRelationSort()
    {
        Request::replace(['sort' => 'profile.phone', 'direction' => 'desc']);

        $this->assertSame('http://localhost?sort=profile.phone&direction=asc', SortableLink::url(['profile.phone']));
    }


    public function testUrlWithInvalidRelationSortThrows()
    {
        $this->expectException('\Kyslik\ColumnSortable\Exceptions\ColumnSortableException');

        SortableLink::url(['a.b.c']);
    }


    public function testUrlWithFixedDirection()
    {
        Request::replace(['sort' => 'tag', 'direction' => 'desc']);

        $this->assertSame('http://localhost?sort=tag&direction=desc', SortableLink::url(['tag', ['direction' => 'desc']]));
        $this->assertSame('http://localhost?sort=tag&direction=asc', SortableLink::url(['tag', ['direction' => 'sideways']]));
    }


    public function testUrlWithHref()
    {
        $this->assertSame('http://localhost/users?sort=name&direction=asc#list', SortableLink::url(['name', [], '/users#list']));
        $this->assertSame('http://localhost/users?tab=1&sort=name&direction=asc', SortableLink::url(['name', [], '/users?tab=1']));
    }


    public function testUrlMatchesTheLinkHref()
    {
        Config::set('columnsortable.override_query_string', true);
        Request::replace(['tab' => 'users', 'sort' => 'name', 'direction' => 'asc', 'q' => 'x']);

        $parameters = [['tab' => 'orders', 'q' => null], '/list#t'];
        $link       = SortableLink::render(['name', 'Name', $parameters[0], ['href' => $parameters[1]]]);

        $this->assertStringContainsString('href="'.SortableLink::url(['name', $parameters[0], $parameters[1]]).'"', $link);
    }


    public function testGeneratingTitleWithoutFormattingFunction()
    {
        Config::set('columnsortable.formatting_function', null);
        $link = SortableLink::render(['column']);

        $this->assertSame('<a href="http://localhost?sort=column&direction=asc">column</a><i class=""></i>', $link);
    }

    public function testGeneratingTitle()
    {
        Config::set('columnsortable.formatting_function', 'ucfirst');
        Config::set('columnsortable.format_custom_titles', true);
        $link = SortableLink::render(['column']);

        $this->assertSame('<a href="http://localhost?sort=column&direction=asc">Column</a><i class=""></i>', $link);
    }


    public function testCustomTitle()
    {
        Config::set('columnsortable.formatting_function', 'ucfirst');
        Config::set('columnsortable.format_custom_titles', true);
        $link = SortableLink::render(['column', 'columnTitle']);

        $this->assertSame('<a href="http://localhost?sort=column&direction=asc">ColumnTitle</a><i class=""></i>', $link);
    }


    public function testCustomTitleWithoutFormatting()
    {
        Config::set('columnsortable.formatting_function', 'ucfirst');
        Config::set('columnsortable.format_custom_titles', false);
        $link = SortableLink::render(['column', 'columnTitle']);

        $this->assertSame('<a href="http://localhost?sort=column&direction=asc">columnTitle</a><i class=""></i>', $link);
    }


    public function testCustomTitleWithHTML()
    {
        Config::set('columnsortable.formatting_function', 'ucfirst');
        Config::set('columnsortable.format_custom_titles', true);
        $link = SortableLink::render(['column', new HtmlString('<em>columnTitle</em>')]);

        $this->assertSame('<a href="http://localhost?sort=column&direction=asc"><em>columnTitle</em></a><i class=""></i>', $link);
    }


    public function testCustomHrefAttribute()
    {
        Config::set('columnsortable.sortable_icon', 'fa fa-sort');

        $link = SortableLink::render(['column', 'ColumnTitle', ['a' => 'b'], ['c' => 'd', 'href' => 'http://localhost/custom-path']]);

        $this->assertSame('<a href="http://localhost/custom-path?a=b&sort=column&direction=asc" c="d">ColumnTitle</a><i class="fa fa-sort"></i>', $link);
    }


    public function testCustomHrefFragmentFollowsTheQueryString()
    {
        // https://github.com/Kyslik/column-sortable/issues/179: "/page#tab?sort=..." never sent the sort parameters.
        $link = SortableLink::render(['column', 'ColumnTitle', ['a' => 'b'], ['href' => 'http://localhost/custom-path#tab1']]);
        $this->assertStringContainsString('href="http://localhost/custom-path?a=b&sort=column&direction=asc#tab1"', $link);

        $link = SortableLink::render(['column', 'ColumnTitle', [], ['href' => '/custom-path#tab1']]);
        $this->assertStringContainsString('href="http://localhost/custom-path?sort=column&direction=asc#tab1"', $link);
    }


    public function testFragmentOnlyHrefKeepsTheCurrentPage()
    {
        $link = SortableLink::render(['column', 'ColumnTitle', [], ['href' => '#tab1']]);

        $this->assertStringContainsString('href="http://localhost?sort=column&direction=asc#tab1"', $link);
    }


    public function testCustomHrefWithQueryStringGetsAnAmpersand()
    {
        $link = SortableLink::render(['column', 'ColumnTitle', [], ['href' => 'http://localhost/custom-path?tab=2#list']]);

        $this->assertStringContainsString('href="http://localhost/custom-path?tab=2&sort=column&direction=asc#list"', $link);
    }


    public function testParseParameters()
    {
        $parameters  = ['column'];
        $resultArray = SortableLink::parseParameters($parameters);
        $expected    = ['column', 'column', null, [], []];
        $this->assertEquals($expected, $resultArray);

        $parameters  = ['column', 'ColumnTitle'];
        $resultArray = SortableLink::parseParameters($parameters);
        $expected    = ['column', 'column', 'ColumnTitle', [], []];
        $this->assertEquals($expected, $resultArray);

        $parameters  = ['column', 'ColumnTitle', ['world' => 'matrix']];
        $resultArray = SortableLink::parseParameters($parameters);
        $expected    = ['column', 'column', 'ColumnTitle', ['world' => 'matrix'], []];
        $this->assertEquals($expected, $resultArray);

        $parameters  = ['column', 'ColumnTitle', ['world' => 'matrix'], ['white' => 'rabbit']];
        $resultArray = SortableLink::parseParameters($parameters);
        $expected    = ['column', 'column', 'ColumnTitle', ['world' => 'matrix'], ['white' => 'rabbit']];
        $this->assertEquals($expected, $resultArray);

        $parameters  = ['relation.column'];
        $resultArray = SortableLink::parseParameters($parameters);
        $expected    = ['column', 'relation.column', null, [], []];
        $this->assertEquals($expected, $resultArray);

        $parameters  = ['relation.column', 'ColumnTitle'];
        $resultArray = SortableLink::parseParameters($parameters);
        $expected    = ['column', 'relation.column', 'ColumnTitle', [], []];
        $this->assertEquals($expected, $resultArray);

        $parameters  = ['relation.column', 'ColumnTitle', ['world' => 'matrix']];
        $resultArray = SortableLink::parseParameters($parameters);
        $expected    = ['column', 'relation.column', 'ColumnTitle', ['world' => 'matrix'], []];
        $this->assertEquals($expected, $resultArray);

        $parameters  = ['relation.column', 'ColumnTitle', ['world' => 'matrix'], ['red' => 'pill']];
        $resultArray = SortableLink::parseParameters($parameters);
        $expected    = ['column', 'relation.column', 'ColumnTitle', ['world' => 'matrix'], ['red' => 'pill']];
        $this->assertEquals($expected, $resultArray);
    }


    public function testGetOneToOneSort()
    {
        $sortParameter = 'relation-name.column';
        $resultArray   = SortableLink::explodeSortParameter($sortParameter);
        $expected      = ['relation-name', 'column'];
        $this->assertEquals($expected, $resultArray);

        $sortParameter = 'column';
        $resultArray   = SortableLink::explodeSortParameter($sortParameter);
        $expected      = [];
        $this->assertEquals($expected, $resultArray);
    }


    public function testGetOneToOneSortThrowsException()
    {
        $this->expectException('\Exception');
        $this->expectExceptionCode(0);
        $sortParameter = 'relation-name..column';
        SortableLink::explodeSortParameter($sortParameter);
    }
}
