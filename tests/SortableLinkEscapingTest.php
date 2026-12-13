<?php

namespace Kyslik\ColumnSortable\Tests\SortableLinkEscaping;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Kyslik\ColumnSortable\SortableLink;

/**
 * The 4th @sortablelink parameter (anchor attributes, class and href) may hold text from user data, so a double quote in
 * it must not end the attribute, and a name must not end the tag. Every attribute is written in double quotes, so only
 * the double quote is escaped: anything that was valid HTML renders exactly as it did.
 */
class SortableLinkEscapingTest extends \Orchestra\Testbench\TestCase
{

    private const HREF = 'http://localhost?sort=name&direction=asc';


    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    private function link(array $attributes): string
    {
        return SortableLink::render(['name', 'Name', [], $attributes]);
    }


    public static function unchangedAttributes(): array
    {
        return [
            'plain values' => [['c' => 'd', 'id' => 'name-link'], ' c="d" id="name-link"'],
            'empty string is a boolean attribute' => [['download' => ''], ' download'],
            'null is a boolean attribute' => [['download' => null], ' download'],
            'false is a boolean attribute' => [['download' => false], ' download'],
            'true' => [['data-on' => true], ' data-on="1"'],
            'integer' => [['tabindex' => 5], ' tabindex="5"'],
            'zero integer' => [['tabindex' => 0], ' tabindex="0"'],
            'zero string' => [['tabindex' => '0'], ' tabindex="0"'],
            'list item' => [['download'], ' 0="download"'],
            'existing entity is not escaped twice' => [['title' => 'Tom &amp; Jerry &#8212; &quot;live&quot;'], ' title="Tom &amp; Jerry &#8212; &quot;live&quot;"'],
            'Alpine and Livewire names' => [['@click' => 'open = true', 'x-on:keydown.enter.prevent' => 'go', 'wire:click' => 'sort', ':disabled' => 'busy'], ' @click="open = true" x-on:keydown.enter.prevent="go" wire:click="sort" :disabled="busy"'],
            'data attribute with dashes and dots' => [['data-row.id' => '7'], ' data-row.id="7"'],
            'unicode name and value' => [['data-název' => 'Žluťoučký kůň'], ' data-název="Žluťoučký kůň"'],
            'HtmlString value' => [['title' => new HtmlString('Tom &amp; Jerry')], ' title="Tom &amp; Jerry"'],
            'HtmlString value with a quote is trusted' => [['data-x' => new HtmlString('a" data-y="b')], ' data-x="a" data-y="b"'],
            'single quote' => [['title' => "it's"], ' title="it\'s"'],
            'angle brackets' => [['title' => 'a <b> c'], ' title="a <b> c"'],
            'bare ampersand' => [['title' => 'A & B'], ' title="A & B"'],
            'unknown entity' => [['title' => '&foo; bar'], ' title="&foo; bar"'],
            'entity without a semicolon' => [['title' => '&copy 2024'], ' title="&copy 2024"'],
            'invalid UTF-8 value' => [['title' => "a\xC3b"], " title=\"a\xC3b\""],
            'no-break space in the name' => [["data-\u{A0}x" => 'v'], " data-\u{A0}x=\"v\""],
            'line separator in the name' => [["data-\u{2028}" => 'v'], " data-\u{2028}=\"v\""],
            'invalid UTF-8 name' => [["data-\xC3" => 'v'], " data-\xC3=\"v\""],
            'only href leaves a space' => [['href' => '/users'], ' '],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('unchangedAttributes')]
    public function testValidAttributesRenderUnchanged(array $attributes, string $expected)
    {
        $href = isset($attributes['href']) ? 'http://localhost/users?sort=name&direction=asc' : self::HREF;

        $this->assertSame('<a href="'.$href.'"'.$expected.'>Name</a> <i class="fa fa-sort"></i>', $this->link($attributes));
    }


    public static function escapedAttributes(): array
    {
        return [
            'double quote next to an ampersand and a tag' => [['title' => 'Say "hi" & <b>'], ' title="Say &quot;hi&quot; & <b>"'],
            'quote that would add an event handler' => [['data-name' => 'x" onmouseover="alert(1)'], ' data-name="x&quot; onmouseover=&quot;alert(1)"'],
            'closing the tag' => [['title' => '"><script>alert(1)</script>'], ' title="&quot;><script>alert(1)</script>"'],
            'JSON value' => [['x-data' => '{"open": false}'], ' x-data="{&quot;open&quot;: false}"'],
            'Stringable value' => [['title' => Str::of('x"y')], ' title="x&quot;y"'],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('escapedAttributes')]
    public function testAttributeValuesAreEscaped(array $attributes, string $expected)
    {
        $this->assertSame('<a href="'.self::HREF.'"'.$expected.'>Name</a> <i class="fa fa-sort"></i>', $this->link($attributes));
    }


    public static function invalidNames(): array
    {
        return [
            'double quote' => ['x"y'],
            'single quote' => ["x'y"],
            'space' => ['on click'],
            'tab' => ["on\tclick"],
            'newline' => ["on\nclick"],
            'greater than' => ['x>y'],
            'less than' => ['x<y'],
            'slash' => ['x/y'],
            'equals sign' => ['x=y'],
            'control character' => ["x\0y"],
            'empty' => [''],
            'injected attribute' => ['x onmouseover=alert(1) y'],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('invalidNames')]
    public function testAttributesWithInvalidNamesAreDropped(string $name)
    {
        $this->assertSame(
            '<a href="'.self::HREF.'" id="a" title="b">Name</a> <i class="fa fa-sort"></i>',
            $this->link(['id' => 'a', $name => 'value', 'title' => 'b'])
        );
    }


    public function testInvalidBooleanAttributeIsDropped()
    {
        $this->assertSame(
            '<a href="'.self::HREF.'" id="a">Name</a> <i class="fa fa-sort"></i>',
            $this->link(['id' => 'a', 'x onmouseover=alert(1)' => ''])
        );
    }


    public function testClassIsMergedWithTheConfiguredClassesUnchanged()
    {
        config(['columnsortable.anchor_class' => 'link', 'columnsortable.active_anchor_class' => 'active', 'columnsortable.direction_anchor_class_prefix' => 'dir']);
        request()->merge(['sort' => 'name', 'direction' => 'desc']);

        $this->assertSame(
            '<a class="link active dir-desc btn btn-sm" href="http://localhost?sort=name&direction=asc" id="a">Name</a> <i class="fa fa-sort-alpha-desc"></i>',
            $this->link(['class' => 'btn btn-sm', 'id' => 'a'])
        );
    }


    public function testClassIsEscaped()
    {
        $this->assertSame(
            '<a class="btn&quot; onclick=&quot;alert(1)" href="'.self::HREF.'">Name</a> <i class="fa fa-sort"></i>',
            $this->link(['class' => 'btn" onclick="alert(1)'])
        );
    }


    public function testConfiguredClassesAreEscaped()
    {
        config(['columnsortable.anchor_class' => 'a"b', 'columnsortable.active_anchor_class' => '<c>', 'columnsortable.direction_anchor_class_prefix' => "d'"]);
        request()->merge(['sort' => 'name', 'direction' => 'asc']);

        $this->assertSame(
            '<a class="a&quot;b <c> d\'-asc" href="http://localhost?sort=name&direction=desc">Name</a> <i class="fa fa-sort-alpha-asc"></i>',
            SortableLink::render(['name', 'Name'])
        );
    }


    /**
     * Like the title, an HtmlString is the developer's own HTML and is written as it is.
     */
    public function testHtmlStringClassIsTrusted()
    {
        config(['columnsortable.anchor_class' => 'a"b']);

        $this->assertSame(
            '<a class="a&quot;b btn" data-x="y" href="'.self::HREF.'">Name</a> <i class="fa fa-sort"></i>',
            $this->link(['class' => new HtmlString('btn" data-x="y')])
        );
    }


    public function testClassWithEntitiesAndAmpersandsIsUnchanged()
    {
        $this->assertSame(
            '<a class="a&amp;b c&d" href="'.self::HREF.'">Name</a> <i class="fa fa-sort"></i>',
            $this->link(['class' => 'a&amp;b c&d'])
        );
    }


    public function testIconClassIsEscaped()
    {
        config(['columnsortable.sortable_icon' => 'fa" onmouseover="x']);

        $this->assertSame(
            '<a href="'.self::HREF.'">Name</a> <i class="fa&quot; onmouseover=&quot;x"></i>',
            SortableLink::render(['name', 'Name'])
        );
    }


    public static function hrefs(): array
    {
        return [
            'double quote' => ['/x?a="b"', 'http://localhost/x?a=&quot;b&quot;&sort=name&direction=asc'],
            'quote in the fragment' => ['/x#a"b', 'http://localhost/x?sort=name&direction=asc#a&quot;b'],
            'quote that would add an event handler' => ['/x" onmouseover="alert(1)', 'http://localhost/x&quot; onmouseover=&quot;alert(1)?sort=name&direction=asc'],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('hrefs')]
    public function testDoubleQuotesInTheHrefAreEscaped(string $href, string $expected)
    {
        $this->assertSame('<a href="'.$expected.'" >Name</a> <i class="fa fa-sort"></i>', $this->link(['href' => $href]));
    }


    public static function unchangedHrefs(): array
    {
        return [
            'ampersands and an entity' => ['/x?a=1&b=2&amp;c=3', 'http://localhost/x?a=1&b=2&amp;c=3&sort=name&direction=asc'],
            'single quote' => ["/x?a='b'", "http://localhost/x?a='b'&sort=name&direction=asc"],
            'angle brackets' => ['/x?a=<b>', 'http://localhost/x?a=<b>&sort=name&direction=asc'],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('unchangedHrefs')]
    public function testHrefWithoutADoubleQuoteIsUnchanged(string $href, string $expected)
    {
        $this->assertSame('<a href="'.$expected.'" >Name</a> <i class="fa fa-sort"></i>', $this->link(['href' => $href]));
    }


    public function testRequestPathWithASingleQuoteIsUnchanged()
    {
        Route::get('/{name}', fn () => SortableLink::render(['name', 'Name']));

        $this->assertSame(
            '<a href="http://localhost/o\'brien?sort=name&direction=asc">Name</a> <i class="fa fa-sort"></i>',
            $this->get("/o'brien")->getContent()
        );
    }


    public function testUrlIsNotEscaped()
    {
        $this->assertSame('http://localhost/x?a="b"&sort=name&direction=asc', SortableLink::url(['name', [], '/x?a="b"']));
    }


    public function testBladeDirectiveEscapesAttributesFromData()
    {
        $html = Blade::render(
            "@sortablelink('name', 'Name', [], ['title' => \$title, 'class' => \$class])",
            ['title' => 'Say "hi"', 'class' => 'x"y']
        );

        $this->assertSame('<a class="x&quot;y" href="'.self::HREF.'" title="Say &quot;hi&quot;">Name</a> <i class="fa fa-sort"></i>', $html);
    }
}
