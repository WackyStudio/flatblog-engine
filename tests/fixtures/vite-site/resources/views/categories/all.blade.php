@extends('layouts.base')

@section('title', 'Categories')

@section('content')
    @foreach($categories as $slug => $category)
        <a href="/blog/{{ $slug }}">{{ $category->title }}</a>
    @endforeach
@endsection
