<?php

namespace Kyslik\ColumnSortable\Tests\SortableJoinAndLinkSecurity;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Kyslik\ColumnSortable\SortableLink;

/**
 * Sorting by a self-referencing relation must not change which rows the query returns, and a sort link must never
 * point anywhere but this application. No setUp()/tearDown() override, so the file parses on PHP 5.6 and runs on
 * every PHPUnit/Testbench version of every release line.
 */
class SortableJoinAndLinkSecurityTest extends \Orchestra\Testbench\TestCase
{

    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'joinlinktest');
        $app['config']->set('database.connections.joinlinktest', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }


    private function seedMessages()
    {
        Schema::create('sec_messages', function ($table) {
            $table->increments('id');
            $table->integer('parent_id')->nullable();
            $table->integer('recipient_id');
            $table->string('subject');
            $table->timestamp('deleted_at')->nullable();
        });
        // Every listed row has a parent and a reply, so inner joins (5.1-5.4 lines) and left joins give the same rows.
        $rows = [
            [1, 3, 1, 'm', null],                       // listed
            [2, 1, 2, 'z private to 2', null],          // reply to 1, another recipient
            [3, null, 2, 'a private to 2', null],       // another recipient
            [4, 3, 1, 'deleted', '2020-01-01 00:00:00'], // recipient 1, soft-deleted
            [5, 2, 1, 'x', null],                       // listed
            [6, 5, 2, 'b private to 2', null],          // reply to 5, another recipient
        ];
        foreach ($rows as $r) {
            DB::table('sec_messages')->insert([
                'id' => $r[0], 'parent_id' => $r[1], 'recipient_id' => $r[2], 'subject' => $r[3], 'deleted_at' => $r[4],
            ]);
        }
    }


    /**
     * Ids of recipient 1's messages, in the order ?sort=$sort returns them.
     */
    private function inboxIds($sort, $direction = 'asc')
    {
        // 'order' is the direction parameter on the 5.0-5.4 lines, 'direction' on later ones.
        Request::replace(['sort' => $sort, 'direction' => $direction, 'order' => $direction]);
        $messages = Message::where('sec_messages.recipient_id', 1)->sortable()->get()->all();

        return array_map(function ($message) {
            return (int) $message->id;
        }, $messages);
    }


    public function testSortWithoutJoin()
    {
        $this->seedMessages();
        $this->assertSame([1, 5], $this->inboxIds('subject'));
        $this->assertSame([5, 1], $this->inboxIds('subject', 'desc'));
    }


    public function testSelfJoinBelongsToKeepsFiltersOnTheListedRows()
    {
        $this->seedMessages();
        // Before the fix, the where clause and the SoftDeletes scope filtered the joined (parent) rows instead.
        $this->assertSame([1, 5], $this->inboxIds('parent.subject'), 'parent of 1 is "a private to 2", parent of 5 is "z private to 2"');
        $this->assertSame([5, 1], $this->inboxIds('parent.subject', 'desc'));
    }


    public function testSelfJoinHasOneKeepsFiltersOnTheListedRows()
    {
        $this->seedMessages();
        $this->assertSame([5, 1], $this->inboxIds('firstReply.subject'), 'reply of 1 is "z private to 2", reply of 5 is "b private to 2"');
        $this->assertSame([1, 5], $this->inboxIds('firstReply.subject', 'desc'));
    }


    public function testSelfJoinSelectsTheListedRowsColumns()
    {
        $this->seedMessages();
        Request::replace(['sort' => 'parent.subject', 'direction' => 'asc', 'order' => 'asc']);
        $subjects = array_map(function ($message) {
            return $message->subject;
        }, Message::where('sec_messages.recipient_id', 1)->sortable()->get()->all());
        $this->assertSame(['m', 'x'], $subjects, 'attributes must come from the listed row, not the joined one');
    }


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

        return SortableLink::render(['subject']);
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


    public function testSortUrlNeverLeavesTheApplication()
    {
        foreach (['/javascript://x/%0Aalert(1);%2F%2F', '/https://evil.example/x', '//evil.example/x'] as $uri) {
            $this->renderLinkOn($uri);
            $url = SortableLink::url(['subject']);
            $this->assertStringStartsWith('http://app.test/', $url, "request to $uri gave $url");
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


class Message extends Model
{

    use \Kyslik\ColumnSortable\Sortable;
    use \Illuminate\Database\Eloquent\SoftDeletes;

    protected $table = 'sec_messages';

    public $timestamps = false;

    public $sortable = ['subject'];


    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function parent()
    {
        return $this->belongsTo(Message::class, 'parent_id');
    }


    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function firstReply()
    {
        return $this->hasOne(Message::class, 'parent_id');
    }
}
