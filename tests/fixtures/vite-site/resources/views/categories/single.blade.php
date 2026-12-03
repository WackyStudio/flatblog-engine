@extends('layouts.base')

@section('title', $category)

@section('content')
    <h1>{{ $category }}</h1>
    @foreach($posts as $post)
        <a href="/{{ $post->destination() }}">{{ $post->title }}</a>
    @endforeach
@endsection
