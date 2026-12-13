<?php

namespace Kyslik\ColumnSortable\Tests\SortableLinkHrefScheme;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Kyslik\ColumnSortable\SortableLink;

/**
 * A sort link may only lead to an http(s) URL. An href that would keep another scheme (javascript:, data:, ...) links
 * to the current page instead, as if no href was given. Every other href renders as it did.
 */
class SortableLinkHrefSchemeTest extends \Orchestra\Testbench\TestCase
{

    private const QUERY = 'sort=name&direction=asc';


    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    /**
     * Renders the link, the URL and @sortableurl on a request to /users.
     */
    private function renderOnUsersPage(string $href): array
    {
        Route::get('/users', fn () => json_encode([
            SortableLink::render(['name', 'Name', [], ['href' => $href]]),
            SortableLink::url(['name', [], $href]),
            Blade::render('@sortableurl(\'name\', [], $href)', ['href' => $href]),
        ]));

        return json_decode($this->get('/users')->getContent(), true);
    }


    private function assertLinksTo(string $expected, string $href): void
    {
        [$link, $url, $directive] = $this->renderOnUsersPage($href);

        $this->assertSame('<a href="'.str_replace('"', '&quot;', $expected).'" >Name</a> <i class="fa fa-sort"></i>', $link);
        $this->assertSame($expected, $url);
        $this->assertSame(e($expected), $directive);
    }


    public static function unchangedHrefs(): array
    {
        return [
            'https' => ['https://example.com/users', 'https://example.com/users?'.self::QUERY],
            'http' => ['http://example.com/users', 'http://example.com/users?'.self::QUERY],
            'uppercase scheme' => ['HTTPS://Example.com/users', 'HTTPS://Example.com/users?'.self::QUERY],
            'with a port, query and fragment' => ['https://example.com:8080/u?tab=2#list', 'https://example.com:8080/u?tab=2&'.self::QUERY.'#list'],
            'protocol-relative' => ['//example.com/users', '//example.com/users?'.self::QUERY],
            'root-relative' => ['/admin/users', 'http://localhost/admin/users?'.self::QUERY],
            'relative' => ['admin/users', 'http://localhost/admin/users?'.self::QUERY],
            'fragment only' => ['#list', 'http://localhost/users?'.self::QUERY.'#list'],
            'query only' => ['?page=2', 'http://localhost?page=2&'.self::QUERY],
            'route()' => ['http://localhost/admin', 'http://localhost/admin?'.self::QUERY],
            'colon in the path' => ['/users/a:b', 'http://localhost/users/a:b?'.self::QUERY],
            'colon in the query' => ['/users?time=10:30', 'http://localhost/users?time=10:30&'.self::QUERY],
            'colon in the fragment' => ['/users#a:b', 'http://localhost/users?'.self::QUERY.'#a:b'],
            'javascript: that url() makes a path' => ['javascript:alert(1)', 'http://localhost/javascript:alert(1)?'.self::QUERY],
            'data: that url() makes a path' => ['data:text/html;base64,PHNjcmlwdD4=', 'http://localhost/data:text/html;base64,PHNjcmlwdD4=?'.self::QUERY],
            'leading space that url() makes a path' => [' javascript://x/%0Aalert(1)//', 'http://localhost/ javascript://x/%0Aalert(1)?'.self::QUERY],
            'tab in the scheme that url() makes a path' => ["java\tscript://x/%0Aalert(1)//", "http://localhost/java\tscript://x/%0Aalert(1)?".self::QUERY],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('unchangedHrefs')]
    public function testHrefRendersUnchanged(string $href, string $expected)
    {
        $this->assertLinksTo($expected, $href);
    }


    public static function otherSchemes(): array
    {
        return [
            'javascript' => ['javascript://x/%0Aalert(document.domain)//'],
            'mixed-case javascript' => ['JaVaScRiPt://x/%0Aalert(1)//'],
            'vbscript' => ['vbscript://x/%0Amsgbox(1)'],
            'data' => ['data://text/html,<script>alert(1)</script>'],
            'mailto' => ['mailto:ann@example.com'],
            'tel' => ['tel:+421900000000'],
            'sms' => ['sms:+421900000000'],
            'ftp' => ['ftp://example.com/users'],
            'file' => ['file:///etc/passwd'],
        ];
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('otherSchemes')]
    public function testHrefWithAnotherSchemeLinksToTheCurrentPage(string $href)
    {
        $this->assertLinksTo('http://localhost/users?'.self::QUERY, $href);
    }


    public function testFragmentOfAnHrefWithAnotherSchemeIsKept()
    {
        $this->assertLinksTo('http://localhost/users?'.self::QUERY.'#list', 'javascript://x/%0Aalert(1)//#list');
    }


    public function testQueryParametersAreKeptWhenTheHrefFallsBack()
    {
        Route::get('/users', fn () => SortableLink::render(['name', 'Name', ['tab' => '2'], ['href' => 'javascript://x/%0Aalert(1)//']]));

        $this->assertSame(
            '<a href="http://localhost/users?tab=2&search=ann&sort=name&direction=asc" >Name</a> <i class="fa fa-sort"></i>',
            $this->get('/users?search=ann')->getContent()
        );
    }


    public function testBladeDirectiveFallsBackWithAnHrefFromData()
    {
        Route::get('/users', fn () => Blade::render(
            "@sortablelink('name', 'Name', [], ['href' => \$returnTo])",
            ['returnTo' => 'javascript://x/%0Aalert(1)//']
        ));

        $this->assertSame('<a href="http://localhost/users?sort=name&direction=asc" >Name</a> <i class="fa fa-sort"></i>', $this->get('/users')->getContent());
    }
}
