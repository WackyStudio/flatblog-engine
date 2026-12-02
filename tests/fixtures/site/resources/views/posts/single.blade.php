@extends('layouts.base')

@section('title', $post->seo_title)

@section('meta')
    <meta name="description" content="{{ $post->seo_description }}">
    <meta name="keywords" content="{{ $post->seo_keywords }}">
    <meta property="og:url" content="{{ $post->fb_url }}">
    <meta property="og:image" content="{{ $config->get('site-domain') }}{{ $post->header_image }}">
@endsection

@section('content')
    <article>
        <img src="{{ $post->image }}" alt="{{ $post->alt }}">
        <h1>{{ $post->title }}</h1>
        <time datetime="{{ $post->date->toDateString() }}">{{ $post->date->format('j F Y') }}</time>
        <a href="/{{ $post->categoryLink }}">{{ $post->category }}</a>
        {!! $post->content !!}
    </article>

    <h2>Related</h2>
    @foreach($post->relations as $related)
        @if($related)
            <a href="/{{ $related->destination() }}">{{ $related->title }}</a>
        @endif
    @endforeach
@endsection
