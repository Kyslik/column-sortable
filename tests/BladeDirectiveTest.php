<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Request;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every way of writing the directives' arguments, rendered through Blade. Blade already removes the parentheses around
 * a directive's arguments, so a first argument that starts with "(" (a cast, a parenthesized expression) must reach
 * array() whole. Arguments wrapped in an extra pair of parentheses worked before and must keep working.
 */
class BladeDirectiveTest extends \Orchestra\Testbench\TestCase
{

    private const LINK = 'http://localhost?sort=name&direction=asc';

    private const ICON = ' <i class="fa fa-sort"></i>';


    protected function getPackageProviders($app)
    {
        return ['Kyslik\ColumnSortable\ColumnSortableServiceProvider'];
    }


    protected function setUp(): void
    {
        parent::setUp();

        Request::replace([]);
    }


    public static function renderedForms(): array
    {
        return [
            'column only' => [
                "@sortablelink('name')",
                '<a href="'.self::LINK.'">Name</a>'.self::ICON,
            ],
            'column and title' => [
                "@sortablelink('name', 'Title')",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'cast first argument' => [
                "@sortablelink((string) \$column, 'Title')",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'parenthesized first argument followed by more' => [
                "@sortablelink((\$empty ?: 'name'), 'Title', ['tab' => 2])",
                '<a href="http://localhost?tab=2&sort=name&direction=asc">Title</a>'.self::ICON,
            ],
            'parenthesized first argument in a longer expression' => [
                "@sortablelink((\$empty ?? 'name') . '', 'Title')",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'only a parenthesized argument' => [
                "@sortablelink((\$empty ?: 'name'))",
                '<a href="'.self::LINK.'">Name</a>'.self::ICON,
            ],
            // Master cut off this "(" and the last ")", so the title became a stray 2nd argument of render() and the
            // link showed "Name". Changed on purpose: the link now shows the title the template asks for.
            'parenthesized first argument and a last argument ending with a parenthesis' => [
                "@sortablelink((\$column), strtoupper('Title'))",
                '<a href="'.self::LINK.'">TITLE</a>'.self::ICON,
            ],
            'parenthesized first argument and a function call as the title' => [
                "@sortablelink(('name'), trans('fields.title'))",
                '<a href="'.self::LINK.'">Fields.title</a>'.self::ICON,
            ],
            'all arguments wrapped in extra parentheses' => [
                "@sortablelink(('name', 'Title'))",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'extra parentheses around a cast first argument' => [
                "@sortablelink(((string) \$column, 'Title'))",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'extra parentheses around arguments on separate lines ending in a // comment' => [
                "@sortablelink((\n    'name',\n    'Title', // the title\n))",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'extra parentheses around arguments on separate lines ending in a # comment' => [
                "@sortablelink((\n    'name',\n    'Title', # the title\n))",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'space before the parentheses' => [
                "@sortablelink ('name', 'Title')",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'spaces around the arguments' => [
                "@sortablelink( 'name', 'Title' )",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'tabs around the arguments' => [
                "@sortablelink(\t'name'\t)",
                '<a href="'.self::LINK.'">Name</a>'.self::ICON,
            ],
            'arguments on separate lines' => [
                "@sortablelink(\n    'name',\n    'Title'\n)",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'multi-line arrays with a parenthesized value' => [
                "@sortablelink('name', 'Title', [\n  'tab' => 'users',\n  'x' => (1 + 2),\n], ['class' => 'btn'])",
                '<a class="btn" href="http://localhost?tab=users&x=3&sort=name&direction=asc">Title</a>'.self::ICON,
            ],
            'function call as the title' => [
                "@sortablelink('name', trans('fields.address'), ['filter' => 'active, visible'])",
                '<a href="http://localhost?filter=active%2C+visible&sort=name&direction=asc">Fields.address</a>'.self::ICON,
            ],
            'last argument ends with a parenthesis' => [
                "@sortablelink('name', strtoupper('title'))",
                '<a href="'.self::LINK.'">TITLE</a>'.self::ICON,
            ],
            'closing parenthesis inside a string' => [
                "@sortablelink('name', 'Sort :)')",
                '<a href="'.self::LINK.'">Sort :)</a>'.self::ICON,
            ],
            'opening parenthesis inside a string' => [
                "@sortablelink('name', '(Title')",
                '<a href="'.self::LINK.'">(Title</a>'.self::ICON,
            ],
            'string that starts with a parenthesis wrapped in extra parentheses' => [
                "@sortablelink(('name', ')('))",
                '<a href="'.self::LINK.'">)(</a>'.self::ICON,
            ],
            'trailing comma' => [
                "@sortablelink('name', 'Title',)",
                '<a href="'.self::LINK.'">Title</a>'.self::ICON,
            ],
            'README fixed direction ternary' => [
                "@sortablelink('created_at', 'Date', request('sort') === 'created_at' ? [] : ['direction' => 'desc'])",
                '<a href="http://localhost?sort=created_at&direction=desc">Date</a>'.self::ICON,
            ],
            'escaped directive' => [
                "@@sortablelink('name')",
                "@sortablelink('name')",
            ],
            'sortableurl column only' => [
                "@sortableurl('name')",
                'http://localhost?sort=name&amp;direction=asc',
            ],
            'sortableurl README option value' => [
                "<option value=\"@sortableurl('name', ['direction' => 'desc'])\">",
                '<option value="http://localhost?sort=name&amp;direction=desc">',
            ],
            'sortableurl README custom URL' => [
                "@sortableurl('column', ['parameter' => 'smile'], 'http://x.test/r')",
                'http://x.test/r?parameter=smile&amp;sort=column&amp;direction=asc',
            ],
            'sortableurl cast first argument' => [
                "@sortableurl((string) \$column, ['direction' => 'desc'])",
                'http://localhost?sort=name&amp;direction=desc',
            ],
            'sortableurl only a parenthesized argument' => [
                "@sortableurl((\$empty ?: 'name'))",
                'http://localhost?sort=name&amp;direction=asc',
            ],
            'sortableurl extra parentheses around arguments ending in a comment' => [
                "@sortableurl((\n    'name', // the column\n))",
                'http://localhost?sort=name&amp;direction=asc',
            ],
            'sortableurl all arguments wrapped in extra parentheses' => [
                "@sortableurl(('name', ['direction' => 'desc']))",
                'http://localhost?sort=name&amp;direction=desc',
            ],
        ];
    }


    #[DataProvider('renderedForms')]
    public function testDirectiveForm(string $template, string $expected)
    {
        $this->assertSame($expected, Blade::render($template, ['column' => 'name', 'empty' => null]));
    }


    public static function formsWithoutArguments(): array
    {
        return [
            'empty parentheses' => ['@sortablelink()', 'sortablelink'],
            'only spaces' => ['@sortablelink(   )', 'sortablelink'],
            'no parentheses' => ['@sortablelink', 'sortablelink'],
            'no parentheses, inside a tag' => ['<th>@sortablelink</th>', 'sortablelink'],
            'sortableurl empty parentheses' => ['@sortableurl()', 'sortableurl'],
            'sortableurl no parentheses' => ['@sortableurl', 'sortableurl'],
        ];
    }


    public static function emptyExtraParentheses(): array
    {
        return [
            'sortablelink' => ['@sortablelink(())'],
            'sortablelink with a space inside' => ['@sortablelink(( ))'],
            'sortableurl' => ['@sortableurl(())'],
        ];
    }


    /**
     * Master compiled these, and they only failed if the line ran. A view that has one in a branch that never runs
     * must keep rendering.
     */
    #[DataProvider('emptyExtraParentheses')]
    public function testEmptyExtraParenthesesInABranchThatNeverRunsStillRender(string $directive)
    {
        $this->assertSame('ok', Blade::render("@if(false){$directive}@endif ok"));
    }


    #[DataProvider('formsWithoutArguments')]
    public function testDirectiveWithoutArgumentsFailsWithAClearMessage(string $template, string $directive)
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("@{$directive} needs at least the column to sort by.");

        Blade::compileString($template);
    }
}
