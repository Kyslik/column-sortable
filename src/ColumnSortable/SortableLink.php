<?php

namespace Kyslik\ColumnSortable;

use Kyslik\ColumnSortable\Exceptions\ColumnSortableException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

/**
 * Class SortableLink
 * @package Kyslik\ColumnSortable
 */
class SortableLink
{

    /**
     * @param array $parameters
     *
     * @return string
     * @throws \Kyslik\ColumnSortable\Exceptions\ColumnSortableException
     */
    public static function render(array $parameters)
    {
        list($sortColumn, $sortParameter, $title, $queryParameters, $anchorAttributes) = self::parseParameters($parameters);

        $title = self::applyFormatting($title, $sortColumn);

        if ($mergeTitleAs = config('columnsortable.inject_title_as', null)) {
            request()->merge([$mergeTitleAs => $title]);
        }

        $sortedDirection = self::sortedDirection($sortParameter);

        list($icon, $direction) = self::determineDirection($sortColumn, $sortedDirection);
        $direction = self::applyFixedDirection($direction, $queryParameters);

        $trailingTag = self::formTrailingTag($icon);

        $anchorClass = self::getAnchorClass($sortedDirection, $anchorAttributes);

        $anchorAttributesString = self::buildAnchorAttributesString($anchorAttributes);

        $queryString = self::buildQueryString($queryParameters, $sortParameter, $direction);

        $url = self::buildUrl($queryString, $anchorAttributes);

        return '<a'.$anchorClass.' href="'.self::escapeQuotes($url).'"'.$anchorAttributesString.'>'.e($title).$trailingTag;
    }


    /**
     * The URL a @sortablelink with the same column, query parameters and href would link to.
     *
     * @param array $parameters [column, query parameters, href], like the 1st, 3rd and the 4th parameter's 'href' of
     *                          @sortablelink
     *
     * @return string
     * @throws \Kyslik\ColumnSortable\Exceptions\ColumnSortableException
     */
    public static function url(array $parameters)
    {
        $queryParameters  = (isset($parameters[1]) && is_array($parameters[1])) ? $parameters[1] : [];
        $anchorAttributes = isset($parameters[2]) ? ['href' => (string) $parameters[2]] : [];

        list($sortColumn, $sortParameter) = self::parseParameters([$parameters[0]]);

        list(, $direction) = self::determineDirection($sortColumn, self::sortedDirection($sortParameter));
        $direction = self::applyFixedDirection($direction, $queryParameters);

        return self::buildUrl(self::buildQueryString($queryParameters, $sortParameter, $direction), $anchorAttributes);
    }


    /**
     * @param array $parameters
     *
     * @return array
     * @throws \Kyslik\ColumnSortable\Exceptions\ColumnSortableException
     */
    public static function parseParameters(array $parameters)
    {
        //TODO: let 2nd parameter be both title, or default query parameters
        //TODO: needs some checks before determining $title
        $explodeResult    = self::explodeSortParameter($parameters[0]);
        $sortColumn       = (empty($explodeResult)) ? $parameters[0] : $explodeResult[1];
        $title            = (count($parameters) === 1) ? null : $parameters[1];
        $queryParameters  = (isset($parameters[2]) && is_array($parameters[2])) ? $parameters[2] : [];
        $anchorAttributes = (isset($parameters[3]) && is_array($parameters[3])) ? $parameters[3] : [];

        return [$sortColumn, $parameters[0], $title, $queryParameters, $anchorAttributes];
    }


    /**
     * Explodes parameter if possible and returns array [column, relation]
     * Empty array is returned if explode could not run eg: separator was not found.
     *
     * @param $parameter
     *
     * @return array
     *
     * @throws \Kyslik\ColumnSortable\Exceptions\ColumnSortableException
     */
    public static function explodeSortParameter($parameter)
    {
        $separator = config('columnsortable.uri_relation_column_separator', '.');

        if (Str::contains($parameter, $separator)) {
            $oneToOneSort = explode($separator, $parameter);
            if (count($oneToOneSort) !== 2) {
                throw new ColumnSortableException();
            }

            return $oneToOneSort;
        }

        return [];
    }


    /**
     * @param string|\Illuminate\Contracts\Support\Htmlable|null $title
     * @param string $sortColumn
     *
     * @return string
     */
    private static function applyFormatting($title, $sortColumn)
    {
        if ($title instanceof Htmlable) {
            return $title;
        }

        if ($title === null) {
            $title = $sortColumn;
        } elseif ( ! config('columnsortable.format_custom_titles', true)){
            return $title;
        }

        $formatting_function = config('columnsortable.formatting_function', null);
        if ( ! is_null($formatting_function) && function_exists($formatting_function)) {
            $title = call_user_func($formatting_function, $title);
        }

        return $title;
    }


    /**
     * @param string      $sortColumn      the column without its relation, which picks the icon
     * @param string|null $sortedDirection see sortedDirection()
     *
     * @return array [icon class, the direction the link sorts in when clicked]
     */
    private static function determineDirection($sortColumn, $sortedDirection)
    {
        if ($sortedDirection === null) {
            return [config('columnsortable.sortable_icon'), config('columnsortable.default_direction_unsorted', 'asc')];
        }

        $icon = self::selectIcon($sortColumn).self::directionSuffix($sortedDirection);

        return [$icon, $sortedDirection === 'desc' ? 'asc' : 'desc'];
    }


    /**
     * The direction the request sorts this column in, or null when it doesn't sort by it.
     *
     * Follows the rules of Sortable::scopeSortable() and parseParameters(): the request sorts only when sort and
     * direction are both filled and sort is a non-empty string, and any direction other than asc or desc (in any case)
     * means default_direction. A link can't know the model, so a column the model can't sort by still shows as sorted.
     *
     * @param string $sortParameter the column as given to the link, "relation.column" included
     *
     * @return string|null 'asc' or 'desc'
     */
    private static function sortedDirection($sortParameter)
    {
        if ( ! request()->filled(['sort', 'direction'])) {
            return null;
        }

        $sort      = request()->input('sort');
        $direction = request()->input('direction');
        if (empty($sort) || ! self::isStringLike($sort) || ! self::isStringLike($direction)
            || (string) $sort !== (string) $sortParameter) {
            return null;
        }

        $direction = strtolower((string) $direction);
        if ( ! in_array($direction, ['asc', 'desc'], true)) {
            // The query fails on a default_direction other than asc or desc; the link then shows the column unsorted.
            $default   = config('columnsortable.default_direction', 'asc');
            $direction = self::isStringLike($default) ? strtolower((string) $default) : null;
        }

        return in_array($direction, ['asc', 'desc'], true) ? $direction : null;
    }


    /**
     * True for a scalar or Stringable, which can be compared as a string. Comparing strings, not with ==, keeps a
     * JSON true from matching every column name.
     *
     * @param mixed $value
     *
     * @return bool
     */
    private static function isStringLike($value)
    {
        return is_scalar($value) || $value instanceof \Stringable;
    }


    /**
     * The asc or desc suffix that icons and the direction class end with.
     *
     * @param string $direction 'asc' or 'desc'
     *
     * @return string
     */
    private static function directionSuffix($direction)
    {
        return $direction === 'asc'
            ? config('columnsortable.asc_suffix', '-asc')
            : config('columnsortable.desc_suffix', '-desc');
    }


    /**
     * A 'direction' of asc or desc in the query parameters fixes the direction instead of toggling it. The icon and
     * classes still show how the column is sorted now. Any other value is ignored, like in the request.
     *
     * @param string $direction
     * @param array  $queryParameters 'direction' is removed, so it never reaches the query string twice
     *
     * @return string
     */
    private static function applyFixedDirection($direction, array &$queryParameters)
    {
        if (isset($queryParameters['direction']) && in_array($queryParameters['direction'], ['asc', 'desc'], true)) {
            $direction = $queryParameters['direction'];
        }
        unset($queryParameters['direction']);

        return $direction;
    }


    /**
     * @param $sortColumn
     *
     * @return string
     */
    private static function selectIcon($sortColumn)
    {
        $icon = config('columnsortable.default_icon_set');

        foreach (config('columnsortable.columns', []) as $value) {
            if (in_array($sortColumn, $value['rows'])) {
                $icon = $value['class'];
            }
        }

        return $icon;
    }


    /**
     * @param $icon
     *
     * @return string
     */
    private static function formTrailingTag($icon)
    {
        if ( ! config('columnsortable.enable_icons', true)) {
            return '</a>';
        }

        $iconAndTextSeparator = config('columnsortable.icon_text_separator', '');

        $clickableIcon = config('columnsortable.clickable_icon', false);
        $trailingTag   = $iconAndTextSeparator.'<i class="'.self::escapeQuotes($icon).'"></i>'.'</a>';

        if ($clickableIcon === false) {
            $trailingTag = '</a>'.$iconAndTextSeparator.'<i class="'.self::escapeQuotes($icon).'"></i>';

            return $trailingTag;
        }

        return $trailingTag;
    }


    /**
     * Take care of special case, when `class` is passed to the sortablelink.
     *
     * @param string|null $direction        see sortedDirection()
     * @param array       $anchorAttributes
     *
     * @return string
     */
    private static function getAnchorClass($direction, &$anchorAttributes = [])
    {
        $class = [];

        $anchorClass = config('columnsortable.anchor_class', null);
        if ($anchorClass !== null) {
            $class[] = $anchorClass;
        }

        $activeClass = config('columnsortable.active_anchor_class', null);
        if ($activeClass !== null && $direction !== null) {
            $class[] = $activeClass;
        }

        $directionClassPrefix = config('columnsortable.direction_anchor_class_prefix', null);
        if ($directionClassPrefix !== null && $direction !== null) {
            $class[] = $directionClassPrefix.self::directionSuffix($direction);
        }

        $class = array_map([self::class, 'escapeQuotes'], $class);

        if (isset($anchorAttributes['class'])) {
            $class = array_merge($class, explode(' ', self::escapeQuotes($anchorAttributes['class'])));
            unset($anchorAttributes['class']);
        }

        return (empty($class)) ? '' : ' class="'.implode(' ', $class).'"';
    }


    /**
     * @param $queryParameters
     * @param $sortParameter
     * @param $direction
     *
     * @return string
     */
    private static function buildQueryString($queryParameters, $sortParameter, $direction)
    {
        $persistParameters = [];
        foreach (request()->except('sort', 'direction', 'page') as $key => $value) {
            // Objects can reach the request through a JSON bag set by the app, or as Stringable values. A plain
            // object is kept like an array and a Stringable as its string. Uploaded files and any other object are
            // dropped: they do not belong in a URL, and strlen() on them threw a TypeError.
            if ($value instanceof \stdClass) {
                $value = (array) $value;
            } elseif (is_object($value)) {
                if ($value instanceof \SplFileInfo || ! method_exists($value, '__toString')) {
                    continue;
                }
                $value = (string) $value;
            }

            if (is_array($value) ? $value === [] : strlen((string) $value) === 0) {
                continue;
            }

            $persistParameters[$key] = $value;
        }
        // By default the current request wins over the 3rd @sortablelink parameter, which then only fills in missing
        // keys. With override_query_string the 3rd parameter wins, so it can change or (with null) drop a value.
        $parameters = config('columnsortable.override_query_string', false)
            ? array_merge($persistParameters, $queryParameters)
            : array_merge($queryParameters, $persistParameters);

        return http_build_query(array_merge($parameters, [
            'sort'      => $sortParameter,
            'direction' => $direction,
        ]));
    }


    private static function buildAnchorAttributesString($anchorAttributes)
    {
        if (empty($anchorAttributes)) {
            return '';
        }

        unset($anchorAttributes['href']);

        $attributes = [];
        foreach ($anchorAttributes as $k => $v) {
            // A name with ASCII whitespace, a quote, '<', '>', '/', '=' or a control character would end the name or the
            // tag, so the attribute is dropped. Names like @click, :class and x-on:click.prevent are valid HTML and kept.
            if (preg_match('/^[^ "\'<>\/=\x00-\x1F\x7F]+$/', (string) $k) !== 1) {
                continue;
            }

            $attributes[] = $k.('' != $v ? '="'.(is_array($v) ? $v : self::escapeQuotes($v)).'"' : '');
        }

        return ' '.implode(' ', $attributes);
    }


    /**
     * Escapes the double quote, the only character that ends a double-quoted attribute value. Everything else is left
     * as it is, so a value that was valid HTML renders unchanged. Like the title, an Htmlable (new HtmlString(...)) is
     * the developer's own HTML and is written as it is.
     *
     * @param string|\Stringable|\Illuminate\Contracts\Support\Htmlable $value
     *
     * @return string
     */
    private static function escapeQuotes($value)
    {
        if ($value instanceof Htmlable) {
            return $value->toHtml();
        }

        return str_replace('"', '&quot;', (string) $value);
    }

    private static function buildUrl($queryString, $anchorAttributes)
    {
        // A fragment must follow the query string: in "/page#tab?sort=x" the browser treats "tab?sort=x" as the
        // fragment and never sends the sort parameters.
        $href     = isset($anchorAttributes['href']) ? (string) $anchorAttributes['href'] : '';
        $fragment = '';
        if (($hashPosition = strpos($href, '#')) !== false) {
            $fragment = substr($href, $hashPosition);
            $href     = substr($href, 0, $hashPosition);
        }

        if ($href !== '') {
            $separator = strpos($href, '?') === false ? '?' : '&';
            $url       = url($href.$separator.$queryString);

            // url() keeps any URL it considers valid, javascript://x/%0Aalert(1)// included. A sort link may only
            // lead to an http(s) URL; with any other scheme it links to the current page, as without an href.
            if ( ! self::hasOtherScheme($url)) {
                return $url.$fragment;
            }
        }

        // Root-relative, so url() never mistakes the request path for an absolute URL: a request to
        // /javascript://x/... or /https://evil.example/ would otherwise become the link's href.
        return url('/'.ltrim(request()->path(), '/').'?'.$queryString).$fragment;
    }


    /**
     * Whether the URL starts with a scheme other than http or https. Like browsers, leading spaces and control
     * characters, and tabs and newlines inside the scheme, are ignored.
     *
     * @param string $url
     *
     * @return bool
     */
    private static function hasOtherScheme($url)
    {
        $url = preg_replace('/[\t\n\r]/', '', ltrim($url, "\x00..\x20"));

        return preg_match('/^([a-z][a-z0-9+.\-]*):/i', $url, $matches) === 1
            && ! in_array(strtolower($matches[1]), ['http', 'https'], true);
    }

}
