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

        list($icon, $direction) = self::determineDirection($sortColumn, $sortParameter);
        $direction = self::applyFixedDirection($direction, $queryParameters);

        $trailingTag = self::formTrailingTag($icon);

        $anchorClass = self::getAnchorClass($sortParameter, $anchorAttributes);

        $anchorAttributesString = self::buildAnchorAttributesString($anchorAttributes);

        $queryString = self::buildQueryString($queryParameters, $sortParameter, $direction);

        $url = self::buildUrl($queryString, $anchorAttributes);

        return '<a'.$anchorClass.' href="'.$url.'"'.$anchorAttributesString.'>'.e($title).$trailingTag;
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

        list(, $direction) = self::determineDirection($sortColumn, $sortParameter);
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
     * @param $sortColumn
     * @param $sortParameter
     *
     * @return array
     */
    private static function determineDirection($sortColumn, $sortParameter)
    {
        $icon = self::selectIcon($sortColumn);

        if (request()->input('sort') == $sortParameter && in_array(request()->input('direction'), ['asc', 'desc'])) {
            $icon      .= (request()->input('direction') === 'asc' ? config('columnsortable.asc_suffix', '-asc') :
                config('columnsortable.desc_suffix', '-desc'));
            $direction = request()->input('direction') === 'desc' ? 'asc' : 'desc';

            return [$icon, $direction];
        } else {
            $icon      = config('columnsortable.sortable_icon');
            $direction = config('columnsortable.default_direction_unsorted', 'asc');

            return [$icon, $direction];
        }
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
        $trailingTag   = $iconAndTextSeparator.'<i class="'.$icon.'"></i>'.'</a>';

        if ($clickableIcon === false) {
            $trailingTag = '</a>'.$iconAndTextSeparator.'<i class="'.$icon.'"></i>';

            return $trailingTag;
        }

        return $trailingTag;
    }


    /**
     * Take care of special case, when `class` is passed to the sortablelink.
     *
     * @param       $sortColumn
     *
     * @param array $anchorAttributes
     *
     * @return string
     */
    private static function getAnchorClass($sortColumn, &$anchorAttributes = [])
    {
        $class = [];

        $anchorClass = config('columnsortable.anchor_class', null);
        if ($anchorClass !== null) {
            $class[] = $anchorClass;
        }

        $activeClass = config('columnsortable.active_anchor_class', null);
        if ($activeClass !== null && self::shouldShowActive($sortColumn)) {
            $class[] = $activeClass;
        }

        $directionClassPrefix = config('columnsortable.direction_anchor_class_prefix', null);
        if ($directionClassPrefix !== null && self::shouldShowActive($sortColumn)) {
            $class[] = $directionClassPrefix.(request()->input('direction') === 'asc' ? config('columnsortable.asc_suffix', '-asc') :
                    config('columnsortable.desc_suffix', '-desc'));
        }

        if (isset($anchorAttributes['class'])) {
            $class = array_merge($class, explode(' ', $anchorAttributes['class']));
            unset($anchorAttributes['class']);
        }

        return (empty($class)) ? '' : ' class="'.implode(' ', $class).'"';
    }


    /**
     * @param $sortColumn
     *
     * @return boolean
     */
    private static function shouldShowActive($sortColumn)
    {
        return request()->has('sort') && request()->input('sort') == $sortColumn;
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
            $attributes[] = $k.('' != $v ? '="'.$v.'"' : '');
        }

        return ' '.implode(' ', $attributes);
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

        if ($href === '') {
            // Root-relative, so url() never mistakes the request path for an absolute URL: a request to
            // /javascript://x/... or /https://evil.example/ would otherwise become the link's href.
            return url('/'.ltrim(request()->path(), '/').'?'.$queryString).$fragment;
        }

        $separator = strpos($href, '?') === false ? '?' : '&';

        return url($href.$separator.$queryString).$fragment;
    }

}
