@extends('layouts.base')

@section('title', $category)

@section('content')
    <h1>{{ $category }}</h1>
    @include('partials.categories')
    @foreach($posts as $post)
        @include('partials.post-card')
    @endforeach
@endsection
