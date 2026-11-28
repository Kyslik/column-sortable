<?php

/**
 * A sort link must never point anywhere but this application. No setUp()/tearDown() override, so the file parses on
 * PHP 5.6 and runs with every PHPUnit/Testbench version of this release line.
 */
class SortableLinkSecurityTest extends \Orchestra\Testbench\TestCase
{

    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('app.url', 'http://app.test');
    }


    // ---- sort links ----------------------------------------------------------------------------------------------

    private function renderLinkOn($requestUri)
    {
        // Built from server variables like a real request: Request::create() would parse "//x" as a host.
        $request = new \Illuminate\Http\Request([], [], [], [], [], [
            'REQUEST_URI'     => $requestUri,
            'HTTP_HOST'       => 'app.test',
            'SCRIPT_NAME'     => '/index.php',
            'SCRIPT_FILENAME' => '/var/www/public/index.php',
            'REQUEST_METHOD'  => 'GET',
        ]);
        $this->app->instance('request', $request);
        \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
        $this->app['url']->setRequest($request);

        return \Kyslik\ColumnSortable\Sortable::link(['subject']);
    }


    public function testSortLinkNeverLeavesTheApplication()
    {
        $uris = [
            '/javascript://x/%0Aalert(1);%2F%2F',
            '/javascript://x/%0Aalert(document.domain)//',
            '/javascript:alert(1);//x',
            '/https://evil.example/x',
            '/http:/evil.example',
            '//evil.example/x',
        ];
        foreach ($uris as $uri) {
            $html = $this->renderLinkOn($uri);
            $this->assertSame(1, preg_match('#href="http://app\.test/#', $html), "request to $uri rendered $html");
        }
    }


    public function testSortLinkKeepsTheCurrentPath()
    {
        $html = $this->renderLinkOn('/users/list');
        $this->assertSame(1, preg_match('#href="http://app\.test/users/list\?sort=subject&#', $html), $html);

        $html = $this->renderLinkOn('/');
        $this->assertSame(1, preg_match('#href="http://app\.test/?\?sort=subject&#', $html), $html);
    }
}

