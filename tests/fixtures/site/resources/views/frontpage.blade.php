@extends('layouts.base')

@section('title', $headline)

@section('content')
    <h1>{{ $headline }}</h1>
    {!! $content !!}
@endsection
