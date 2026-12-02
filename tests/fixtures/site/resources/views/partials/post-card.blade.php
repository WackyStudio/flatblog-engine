<article class="{{ $post->featured_post ? 'featured' : '' }}">
    <img src="{{ $post->thumbnail }}" alt="{{ $post->alt }}">
    <h2><a href="/{{ $post->destination() }}">{{ $post->title }}</a></h2>
    <time>{{ $post->date->format('Y-m-d') }}</time>
    <a href="/{{ $post->categoryLink }}">{{ $post->category }}</a>
    <p>{{ $post->summary }}</p>
</article>
