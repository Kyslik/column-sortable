<?php

namespace Kyslik\ColumnSortable\Tests\SortableRelationSelect;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Sorting by a relation column joins the related table. The join must keep the columns the query already selects
 * (withCount() aggregates, custom selects), and must still select only the listed model's columns when the query
 * selects nothing itself. See https://github.com/Kyslik/column-sortable/issues/49 and #224, fixed by #214.
 */
class SortableRelationSelectTest extends \Orchestra\Testbench\TestCase
{

    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'relationselecttest');
        $app['config']->set('database.connections.relationselecttest', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }


    private function seedAuthors()
    {
        Schema::create('sel_authors', function ($table) {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('sel_bios', function ($table) {
            $table->increments('id');
            $table->integer('sel_author_id');
            $table->string('name');
        });
        Schema::create('sel_books', function ($table) {
            $table->increments('id');
            $table->integer('sel_author_id');
        });

        // Sorted by bio name the order is 2, 3, 1; by author name it is 1, 2, 3.
        DB::table('sel_authors')->insert([['id' => 1, 'name' => 'ann'], ['id' => 2, 'name' => 'bob'], ['id' => 3, 'name' => 'cid']]);
        DB::table('sel_bios')->insert([
            ['id' => 10, 'sel_author_id' => 1, 'name' => 'zeta'],
            ['id' => 20, 'sel_author_id' => 2, 'name' => 'alpha'],
            ['id' => 30, 'sel_author_id' => 3, 'name' => 'mu'],
        ]);
        DB::table('sel_books')->insert([
            ['sel_author_id' => 1], ['sel_author_id' => 1], ['sel_author_id' => 1],
            ['sel_author_id' => 2],
        ]);
    }


    private function sortBy($sort, $direction = 'asc')
    {
        Request::replace(['sort' => $sort, 'direction' => $direction]);
    }


    public function testWithCountSurvivesRelationSort()
    {
        $this->seedAuthors();
        $this->sortBy('bio.name');

        $counts = [];
        foreach (Author::withCount('books')->sortable()->get() as $author) {
            $counts[(int) $author->id] = $author->books_count === null ? null : (int) $author->books_count;
        }

        $this->assertSame([2 => 1, 3 => 0, 1 => 3], $counts, 'books_count must be kept and rows ordered by bio name');
    }


    public function testCustomSelectSurvivesRelationSort()
    {
        $this->seedAuthors();
        $this->sortBy('bio.name', 'desc');

        $rows = Author::select('sel_authors.id', DB::raw('upper(sel_authors.name) as shout'))->sortable()->get();

        $this->assertSame(['ANN', 'CID', 'BOB'], $rows->pluck('shout')->all(), 'custom select must be kept and rows ordered by bio name');
        $this->assertNull($rows->first()->getAttribute('name'), 'columns the query did not select must not appear');
    }


    public function testWithoutSelectStillSelectsOnlyTheListedModelsColumns()
    {
        $this->seedAuthors();
        $this->sortBy('bio.name');

        $authors = Author::sortable()->get();

        // Both tables have "id" and "name": without "sel_authors.*" the joined bio row would overwrite them.
        $this->assertSame([2, 3, 1], array_map('intval', $authors->pluck('id')->all()));
        $this->assertSame(['bob', 'cid', 'ann'], $authors->pluck('name')->all());
    }
}


class Author extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'sel_authors';

    public $timestamps = false;

    public $sortable = ['id', 'name'];


    public function bio(): HasOne
    {
        return $this->hasOne(Bio::class, 'sel_author_id');
    }


    public function books(): HasMany
    {
        return $this->hasMany(Book::class, 'sel_author_id');
    }
}


class Bio extends Model
{

    protected $table = 'sel_bios';

    public $timestamps = false;

    public $sortable = ['name'];
}


class Book extends Model
{

    protected $table = 'sel_books';

    public $timestamps = false;
}
