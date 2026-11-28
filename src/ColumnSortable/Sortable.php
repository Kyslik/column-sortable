<?php

namespace Kyslik\ColumnSortable;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Input;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use Kyslik\ColumnSortable\Exceptions\ColumnSortableException;
use BadMethodCallException;
use ErrorException;

/**
 * Trait Sortable.
 */
trait Sortable
{
    /**
     * @param            $query
     * @param array|null $default
     *
     * @return mixed
     */
    public function scopeSortable($query, array $default = null)
    {
        if (Input::has('sort') && Input::has('order')) {
            return $this->queryOrderBuilder($query, Input::only(['sort', 'order']));
        } elseif (!is_null($default)) {
            $default_array = $this->formatDefaultArray($default);
            if (Config::get('columnsortable.allow_request_modification', true) && !empty($default_array)) {
                Request::merge($default_array);
            }
            return $this->queryOrderBuilder($query, $default_array);
        } else {
            return $query;
        }
    }

    /**
     * @param            $query
     * @param HasOne     $relation
     *
     * @return query
     */
    private function queryJoinBuilder($query, HasOne $relation)
    {
        $relatedModel = $relation->getRelated();
        $relatedKey = $relation->getForeignKey(); // table.key
        $relatedTable = $relatedModel->getTable();

        $parentModel = $relation->getParent();
        $parentTable = $parentModel->getTable();
        $parentKey = $parentTable . '.' . $parentModel->primaryKey; // table.key

        return $query->select($parentTable . '.*')->join($relatedTable, $parentKey, '=', $relatedKey);
    }

    /**
     * @param       $query
     * @param array $a
     *
     * @return query
     */
    private function queryOrderBuilder($query, array $a)
    {
        $model = $this;

        $order = array_get($a, 'order', 'asc');
        if (!in_array($order, ['asc', 'desc'])) {
            $order = Config::get('columnsortable.default_order', 'asc');
        }

        $sort = array_get($a, 'sort', null);
        if (!is_null($sort)) {
            if ($oneToOneSort = $this->getOneToOneSortOrNull($sort)) {
                $relationName = $oneToOneSort[0];
                $sort = $oneToOneSort[1];

                // Must run before getRelation(): Eloquent resolves a relation by calling the method of that name.
                $this->assertSortableRelation($relationName);

                try {
                    $relation = $query->getRelation($relationName);
                    $query = $this->queryJoinBuilder($query, $relation);
                } catch (BadMethodCallException $e) {
                    throw new ColumnSortableException($relationName, 1, $e);
                } catch (ErrorException $e) {
                    throw new ColumnSortableException($relationName, 2, $e);
                }

                $model = $relation->getRelated();
            }

            if ($this->columnExists($model, $sort)) {
                return $query->orderBy($sort, $order);
            }
        }

        return $query;
    }

    /**
     * @param array $a
     *
     * @return array
     */
    private function formatDefaultArray(array $a)
    {
        $order = Config::get('columnsortable.default_order', 'asc');
        reset($a);

        if ((bool) count(array_filter(array_keys($a), 'is_string'))) {
            $sort = key($a);
            $order = array_get($a, $sort, $order);
        } else {
            $sort = current($a);
        }

        if (!$sort) {
            return [];
        }

        return ['sort' => $sort, 'order' => $order];
    }

    /**
     * @param array $parameters
     *
     * @return string
     */
    public static function link(array $parameters) //Extending Blade; Blade sends array.
    {
        if (count($parameters) === 1) {
            $parameters[1] = $parameters[0];
        }

        $sort = $sortOriginal = $parameters[0];
        $title = $parameters[1];

        $formatting_function = Config::get('columnsortable.formatting_function', null);

        if (!is_null($formatting_function) && function_exists($formatting_function)) {
            $title = call_user_func($formatting_function, $title);
        }

        $icon = Config::get('columnsortable.default_icon_set');

        if ($oneToOneSort = self::getOneToOneSortOrNull($sort)) {
            $sort = $oneToOneSort[1];
        }

        foreach (Config::get('columnsortable.columns') as $key => $value) {
            if (in_array($sort, $value['rows'])) {
                $icon = $value['class'];
            }
        }

        if (Input::get('sort') == $sortOriginal && in_array(Input::get('order'), ['asc', 'desc'])) {
            $asc_suffix = Config::get('columnsortable.asc_suffix', '-asc');
            $desc_suffix = Config::get('columnsortable.desc_suffix', '-desc');
            $icon = $icon . (Input::get('order') === 'asc' ? $asc_suffix : $desc_suffix);
            $order = Input::get('order') === 'desc' ? 'asc' : 'desc';
        } else {
            $icon = Config::get('columnsortable.sortable_icon');
            $order = Config::get('columnsortable.default_order_unsorted', 'asc');
        }

        $parameters = [
            'sort' => $sortOriginal,
            'order' => $order,
        ];

        $queryString = http_build_query(array_merge(array_filter(Request::except('sort', 'order', 'page')), $parameters));
        $anchorClass = Config::get('columnsortable.anchor_class', null);
        if ($anchorClass !== null) {
            $anchorClass = 'class="' . $anchorClass . '"';
        }

        $iconAndTextSeparator = Config::get('columnsortable.icon_text_separator', '');

        $clickableIcon = Config::get('columnsortable.clickable_icon', false);
        $trailingTag = $iconAndTextSeparator . '<i class="' . $icon . '"></i>' . '</a>' ;
        if ($clickableIcon === false) {
            $trailingTag = '</a>' . $iconAndTextSeparator . '<i class="' . $icon . '"></i>';
        }

        // Root-relative, so url() never mistakes the request path for an absolute URL: a request to
        // /javascript://x/... or /https://evil.example/ would otherwise become the link's href.
        $url = url('/' . ltrim(Request::path(), '/') . '?' . $queryString);

        return '<a ' . $anchorClass . ' href="'. $url . '"' . '>' . htmlentities($title) . $trailingTag;
    }

    /**
     * @param $sort
     *
     * @return array|null
     */
    private static function getOneToOneSortOrNull($sort)
    {
        $separator = Config::get('columnsortable.uri_relation_column_separator', '.');
        if (str_contains($sort, $separator)) {
            $oneToOneSort = explode($separator, $sort);
            if (count($oneToOneSort) !== 2) {
                throw new ColumnSortableException();
            }
            return $oneToOneSort;
        }

        return null;
    }

    /**
     * @param $model
     * @param $column
     *
     * @return bool
     */
    private function columnExists($model, $column)
    {
        if (!isset($model->sortable)) {
            return Schema::hasColumn($model->getTable(), $column);
        } else {
            return in_array($column, $model->sortable);
        }
    }


    /**
     * Decide whether a relation name taken from the request may be passed to getRelation().
     * The method is never called to find out; only its declaration (and, as a last resort, its source) is inspected.
     *
     * @param string $name
     *
     * @throws \Kyslik\ColumnSortable\Exceptions\ColumnSortableException
     */
    private function assertSortableRelation($name)
    {
        if ( ! is_string($name) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new ColumnSortableException((string) $name, 1);
        }

        // An explicit allowlist on the model replaces every other rule.
        if (property_exists($this, 'sortableRelations')) {
            if (in_array($name, (array) $this->sortableRelations, true)) {
                return;
            }

            throw new ColumnSortableException($name, 1);
        }

        if ( ! $this->isRelationMethod($name)) {
            throw new ColumnSortableException($name, 1);
        }
    }


    /**
     * @param string $name
     *
     * @return bool
     */
    private function isRelationMethod($name)
    {
        static $cache = [];

        // method_exists() rules out everything reached through __call(): Builder methods such as truncate().
        // It runs before the cache, so names from the request that are not methods are never stored.
        if ( ! method_exists($this, $name)) {
            return false;
        }

        $key = get_class($this).'::'.strtolower($name);
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $method = new \ReflectionMethod($this, $name);

        if ( ! $method->isPublic() || $method->isStatic() || $method->getNumberOfRequiredParameters() > 0
            || $this->isDeclaredByIlluminate($method)) {
            return $cache[$key] = false;
        }

        // A declared type is trusted either way (return types exist from PHP 7.0).
        if (method_exists($method, 'hasReturnType') && $method->hasReturnType()) {
            return $cache[$key] = $this->reflectionTypeIsRelation($method->getReturnType());
        }

        $docType = $this->docblockReturnType($method);
        if ( ! is_null($docType)) {
            return $cache[$key] = $this->docblockTypeIsRelation($docType);
        }

        return $cache[$key] = $this->bodyStartsWithRelationBuilder($method);
    }


    /**
     * True when the method comes from an Illuminate\ class, or from an Illuminate\ trait used anywhere in the hierarchy.
     *
     * @param \ReflectionMethod $method
     *
     * @return bool
     */
    private function isDeclaredByIlluminate(\ReflectionMethod $method)
    {
        $declaringClass = $method->getDeclaringClass();
        if (strpos($declaringClass->getName(), 'Illuminate\\') === 0) {
            return true;
        }

        // getDeclaringClass() reports the using class for trait methods, so match the method's file against the traits.
        $file = $method->getFileName();
        for ($class = $declaringClass; $class; $class = $class->getParentClass()) {
            foreach ($this->collectTraits($class) as $trait) {
                if ($trait->getFileName() === $file) {
                    return strpos($trait->getName(), 'Illuminate\\') === 0;
                }
            }
        }

        return false;
    }


    /**
     * @param \ReflectionClass $class
     *
     * @return \ReflectionClass[]
     */
    private function collectTraits(\ReflectionClass $class)
    {
        $traits = [];
        foreach ($class->getTraits() as $trait) {
            $traits[] = $trait;
            $traits   = array_merge($traits, $this->collectTraits($trait));
        }

        return $traits;
    }


    /**
     * @param \ReflectionType $type
     *
     * @return bool
     */
    private function reflectionTypeIsRelation($type)
    {
        $types = ($type instanceof \ReflectionUnionType) ? $type->getTypes() : [$type];

        $names = [];
        foreach ($types as $singleType) {
            // ReflectionNamedType::getName() exists from PHP 7.1; PHP 7.0 only has __toString().
            $names[] = ($singleType instanceof \ReflectionNamedType) ? $singleType->getName() : (string) $singleType;
        }

        return $this->typeNamesAreRelations($names, false);
    }


    /**
     * The type part of the first @return tag, with generics removed; null when there is no @return tag.
     *
     * @param \ReflectionMethod $method
     *
     * @return string|null
     */
    private function docblockReturnType(\ReflectionMethod $method)
    {
        $doc = $method->getDocComment();
        if ($doc === false || ! preg_match('/@return\s+([^\r\n*]*)/', $doc, $matches)) {
            return null;
        }

        $type = $matches[1];
        do {
            $type = preg_replace('/<[^<>]*>|\{[^{}]*\}/', '', $type, -1, $count);
        } while ($count > 0);

        $type = preg_split('/\s+/', trim($type));

        return str_replace(['(', ')'], '', $type[0]);
    }


    /**
     * @param string $type
     *
     * @return bool
     */
    private function docblockTypeIsRelation($type)
    {
        if ($type === '' || strpos($type, '&') !== false) {
            return false;
        }

        return $this->typeNamesAreRelations(explode('|', $type), true);
    }


    /**
     * Every non-null type must be an Eloquent Relation, and there must be at least one.
     * Docblock short names (HasOne) resolve only against Illuminate\Database\Eloquent\Relations.
     *
     * @param string[] $names
     * @param bool     $fromDocblock
     *
     * @return bool
     */
    private function typeNamesAreRelations(array $names, $fromDocblock)
    {
        $relations = 0;
        foreach ($names as $name) {
            $name = ltrim($name, '?');
            if (strtolower($name) === 'null') {
                continue;
            }

            if ($fromDocblock) {
                $name = strpos($name, '\\') === false ? 'Illuminate\\Database\\Eloquent\\Relations\\'.$name : ltrim($name, '\\');
            }

            if ( ! preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $name) || ! class_exists($name)
                || ! is_a($name, Relation::class, true)) {
                return false;
            }
            $relations++;
        }

        return $relations > 0;
    }


    /**
     * Last resort for relations declared without a return type or @return tag (the style shown in older READMEs):
     * read the method's source and accept it only if its first statement is `return $this-><relation builder>(`.
     * Nothing is executed.
     *
     * @param \ReflectionMethod $method
     *
     * @return bool
     */
    private function bodyStartsWithRelationBuilder(\ReflectionMethod $method)
    {
        $builders = [
            'hasone', 'hasonethrough', 'hasmany', 'hasmanythrough', 'belongsto', 'belongstomany',
            'morphone', 'morphmany', 'morphto', 'morphtomany', 'morphedbymany',
        ];

        $file = $method->getFileName();
        if ($file === false || ! is_file($file) || ! is_readable($file)) {
            return false;
        }

        $lines = file($file);
        if ($lines === false) {
            return false;
        }

        $source = implode('', array_slice($lines, $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1));
        $tokens = token_get_all('<?php '.$source);
        $count  = count($tokens);

        // Find "function <name>", then the "{" that opens its body.
        for ($i = 0; $i < $count; $i++) {
            if (is_array($tokens[$i]) && $tokens[$i][0] === T_FUNCTION) {
                $next = $this->nextCodeToken($tokens, $i + 1);
                if ( ! is_null($next) && is_array($tokens[$next]) && strcasecmp($tokens[$next][1], $method->getName()) === 0) {
                    break;
                }
            }
        }
        for (; $i < $count && $tokens[$i] !== '{'; $i++) {
            if ($tokens[$i] === ';') {
                return false;
            }
        }
        if ($i >= $count) {
            return false;
        }

        // The first statement must be exactly: return $this -> <builder> (
        $expected = [
            function ($token) {
                return is_array($token) && $token[0] === T_RETURN;
            },
            function ($token) {
                return is_array($token) && $token[0] === T_VARIABLE && $token[1] === '$this';
            },
            function ($token) {
                return is_array($token) && $token[0] === T_OBJECT_OPERATOR;
            },
            function ($token) use ($builders) {
                return is_array($token) && $token[0] === T_STRING && in_array(strtolower($token[1]), $builders, true);
            },
            function ($token) {
                return $token === '(';
            },
        ];

        $position = $i + 1;
        foreach ($expected as $matches) {
            $position = $this->nextCodeToken($tokens, $position);
            if (is_null($position) || ! $matches($tokens[$position])) {
                return false;
            }
            $position++;
        }

        return true;
    }


    /**
     * @param array $tokens
     * @param int   $index
     *
     * @return int|null index of the next token that is not whitespace or a comment
     */
    private function nextCodeToken(array $tokens, $index)
    {
        for ($count = count($tokens); $index < $count; $index++) {
            if ( ! is_array($tokens[$index]) || ! in_array($tokens[$index][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $index;
            }
        }

        return null;
    }
}
