@extends('layouts.base')

@section('title', $title)

@section('meta')
    @if(isset($meta))
        <meta name="description" content="{{ $meta['description'] }}">
        <meta name="keywords" content="{{ implode(', ', $meta['keywords']) }}">
    @endif
@endsection

@section('content')
    <h1>{{ $title }}</h1>
    {!! $content !!}

    @if(isset($sidebar))
        <aside>
            <h2>{{ $sidebar['heading'] }}</h2>
            {!! $sidebar['body'] !!}
            <a href="/media/{{ $sidebar['download']->getBasename() }}">{{ $sidebar['download']->getFilename() }} ({{ $sidebar['download']->getExtension() }}, {{ $sidebar['download']->getSize() }} bytes)</a>
        </aside>
    @endif

    @if(isset($gallery))
        <?php ksort($gallery); ?>
        <ul class="gallery">
            @foreach($gallery as $key => $item)
                @if(is_string($item))
                    <li class="caption" data-key="{{ $key }}">{!! $item !!}</li>
                @else
                    <li data-key="{{ $key }}">{{ $item->getBasename() }} {{ $item->getPath() }}</li>
                @endif
            @endforeach
        </ul>
    @endif
@endsection
