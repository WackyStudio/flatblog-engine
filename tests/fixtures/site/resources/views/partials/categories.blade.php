<ul class="categories">
    @foreach($categories as $slug => $category)
        <li><a href="/{{ $config->get('posts.prefix') }}/{{ $slug }}">{{ $category->title }} ({{ $category->postsCount }})</a></li>
    @endforeach
</ul>
