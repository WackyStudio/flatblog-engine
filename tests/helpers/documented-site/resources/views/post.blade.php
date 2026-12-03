{!! json_encode([
    'vars' => array_values(array_filter(array_keys(get_defined_vars()['__data']), function ($key) { return strpos($key, '__') !== 0; })),
    'destination' => $post->destination(),
    'category' => $post->category,
    'categoryLink' => $post->categoryLink,
    'slugTitle' => $post->slugTitle,
    'date' => $post->date->format('Y-m-d H:i'),
    'relations' => array_map(function ($related) { return $related === null ? null : $related->title; }, $post->relations),
    'extra' => property_exists($post, 'extra_key'),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
