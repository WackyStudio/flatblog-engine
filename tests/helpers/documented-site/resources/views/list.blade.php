{!! json_encode([
    'vars' => array_values(array_filter(array_keys(get_defined_vars()['__data']), function ($key) { return strpos($key, '__') !== 0; })),
    'posts' => collect($posts ?? [])->map(function ($post) { return $post->title; })->values()->all(),
    'categories' => collect($categories ?? [])->map(function ($category) { return $category->title . ':' . $category->postsCount; })->all(),
    'currentPage' => $currentPage ?? null,
    'totalPages' => $totalPages ?? null,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
