@extends('layouts.base')

@section('title', 'Blog')

@section('content')
    @if(isset($categories))
        @include('partials.categories')
    @endif

    @foreach($posts as $post)
        @include('partials.post-card')
    @endforeach

    @include('partials.pagination')
@endsection
