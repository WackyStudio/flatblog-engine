{{ is_array($posts) ? 'array' : 'other' }}:@foreach(collect($posts)->sortByDesc(function ($p) { return $p->date; }) as $post){{ $post->title }},@endforeach
