@extends('layouts.base')

@section('title', 'Blog')

@section('content')
    @foreach($posts as $post)
        <h2><a href="/{{ $post->destination() }}">{{ $post->title }}</a></h2>
        <p>{{ $post->summary }}</p>
    @endforeach
@endsection
