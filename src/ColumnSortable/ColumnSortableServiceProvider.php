<?php

namespace Kyslik\ColumnSortable;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * Class ColumnSortableServiceProvider
 * @package Kyslik\ColumnSortable
 */
class ColumnSortableServiceProvider extends ServiceProvider
{

    /**
     * Indicates if loading of the provider is deferred.
     *
     * @var bool
     */
    protected $defer = false;


    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        $this->publishes([
            __DIR__.'/../config/columnsortable.php' => config_path('columnsortable.php'),
        ], 'config');

        Blade::directive('sortablelink', function ($expression) {
            $expression = self::arguments('sortablelink', $expression);

            return "<?php echo \Kyslik\ColumnSortable\SortableLink::render(array ({$expression}));?>";
        });

        // The URL is escaped, so it can go straight into an HTML attribute such as <option value="...">.
        Blade::directive('sortableurl', function ($expression) {
            $expression = self::arguments('sortableurl', $expression);

            return "<?php echo e(\Kyslik\ColumnSortable\SortableLink::url(array ({$expression})));?>";
        });

        request()->macro('allFilled', function (array $keys) {
            foreach ($keys as $key) {
                if ( ! $this->filled($key)) {
                    return false;
                }
            }

            return true;
        });
    }


    /**
     * The directive's arguments, ready to go into array().
     *
     * Blade already removes the parentheses around them. One more pair is removed only when it wraps every argument,
     * as in @sortablelink(('name', 'Title')), which has always worked. A first argument that merely starts with "(",
     * as in @sortablelink(($column ?: 'name'), 'Title'), is left whole.
     *
     * @param string      $directive
     * @param string|null $expression
     *
     * @return string
     *
     * @throws \InvalidArgumentException when the directive has no arguments at all
     */
    private static function arguments(string $directive, ?string $expression): string
    {
        $expression = trim((string) $expression);

        if ($expression === '') {
            throw new \InvalidArgumentException("@{$directive} needs at least the column to sort by.");
        }

        // The inside is kept as written: trimming it would pull a closing "//" comment onto the line with ")".
        // @sortablelink(()) compiles to array () and fails only if it runs, as it always has.
        if (self::isWrappedInParentheses($expression)) {
            $expression = substr($expression, 1, -1);
        }

        return $expression;
    }


    /**
     * True when the expression's first "(" is closed by its last character. The tokenizer keeps parentheses inside
     * strings and comments out of the count, and reads (string) as a cast, not as a parenthesis.
     *
     * @param string $expression
     *
     * @return bool
     */
    private static function isWrappedInParentheses(string $expression): bool
    {
        $tokens = array_slice(token_get_all('<?php '.$expression), 1);
        if (($tokens[0] ?? null) !== '(' || end($tokens) !== ')') {
            return false;
        }

        $last  = count($tokens) - 1;
        $depth = 0;
        foreach ($tokens as $index => $token) {
            if ($token === '(') {
                $depth++;
            } elseif ($token === ')' && --$depth === 0) {
                return $index === $last;
            }
        }

        return false;
    }


    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/columnsortable.php', 'columnsortable');
    }
}
