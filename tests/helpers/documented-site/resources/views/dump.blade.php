@php
$__dump = function ($value) use (&$__dump) {
    if ($value instanceof \WackyStudio\Flatblog\File) {
        return 'File:' . $value->getPath();
    }
    if (is_object($value)) {
        return get_class($value);
    }
    return is_array($value) ? array_map($__dump, $value) : $value;
};
$__vars = array_filter(get_defined_vars()['__data'], function ($key) {
    return strpos($key, '__') !== 0;
}, ARRAY_FILTER_USE_KEY);
ksort($__vars);
@endphp
{!! json_encode($__dump($__vars), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
