# Templates (Blade)

Templates are Blade views in `resources/views/` (`*.blade.php`). The engine keeps **Blade 5.2**'s directives and escaping, so templates written for old sites render the same. Compiled views are cached in `temp/views-<hash>/`, one folder per engine version, so an engine upgrade recompiles them by itself.

## Rules

### Variables each template gets

Every template also gets `$config` (see [config-yml.md](config-yml.md)), and `$flatblogImages` when `config.yml` has `images:` (see [images.md](images.md)).

| Template | Variables |
|---|---|
| a page's `template` | every key of its `settings.yml` except `template`, by name (`title:` → `$title`) |
| `posts.templates.single` | `$post` |
| `posts.templates.all-posts` | `$posts` (newest first), `$categories`; when paginated also `$currentPage`, `$totalPages` |
| `posts.templates.single-category` | `$category` (its name), `$posts`, `$categories` |
| `posts.templates.all-categories` | `$categories` |

- `$categories` maps the category slug to an object with `title` and `postsCount`: `@foreach($categories as $slug => $c) {{ $c->title }} ({{ $c->postsCount }}) @endforeach`.
- When the index is paginated, only page 1 gets `$categories`. Use `@if(isset($categories))`.
- `$post` has: `title`, `summary`, `content` (HTML), `image`, `thumbnail`, `alt`, `featured_post`, `seo_title`, `seo_description`, `seo_keywords`, `fb_url`, `header_image`, `date` (a Carbon date: `->format('j F Y')`, `->toDateString()`), `category` (the folder name, first letter capitalised), `categoryLink` (`blog/news`), `slugTitle` (the folder name), `relations` (related posts or `null`, see [settings-yml.md](settings-yml.md)) and `destination()` (`blog/news/launch-day`).
- `$posts` and `$categories` are plain PHP arrays. Wrap them in `collect(...)` for collection methods such as `sortByDesc` or `take`.
- URLs have no leading slash: write `href="/{{ $post->destination() }}"`.

### Blade subset

Supported (Blade 5.2):

- Control: `@if @elseif @else @endif`, `@unless`, `@foreach`, `@forelse … @empty … @endforelse`, `@for`, `@while`, `@continue`, `@break`.
- Layout: `@extends`, `@section … @endsection`, `@section … @show`, `@yield('name', 'default')`, `@include('view', [...])`, `@includeIf`, `@each`, `@push`/`@stack`, `@hasSection`.
- PHP: `@php … @endphp`, `@php($x = 1)`, `@unset`, and plain `<?php ?>`. Any PHP function works (`date()`, `getenv()`, `json_decode()`).
- Echo: `{{ $x }}` escapes with `htmlentities` and does **not** double-encode (`é` → `&eacute;`, `&amp;` stays `&amp;`). `{!! $x !!}` prints raw HTML. `{{{ $x }}}` escapes too. `{{-- comment --}}` is removed together with the newline after it. `@verbatim` and `@@name` print Blade syntax literally.
- `@vite([...])`, the one directive added since 5.2. See [vite.md](vite.md).

Not supported, printed as plain text: every directive added after 5.2, such as `@isset`, `@switch`, `@json`, `@class`, `@auth`, `@once`, `@csrf`, `@env`, `@selected`, and component tags (`<x-alert>`). JSON-LD like `"@context"` and `"@type"` is therefore safe in templates.

## Examples

```blade
{{-- resources/views/posts/single.blade.php --}}
@extends('layouts.base')
@section('title', $post->seo_title)
@section('content')
  <img src="{{ $post->image }}" alt="{{ $post->alt }}">
  <h1>{{ $post->title }}</h1>
  <time datetime="{{ $post->date->toDateString() }}">{{ $post->date->format('j F Y') }}</time>
  <a href="/{{ $post->categoryLink }}">{{ $post->category }}</a>
  {!! $post->content !!}
  @foreach($post->relations as $related)
    @if($related) <a href="/{{ $related->destination() }}">{{ $related->title }}</a> @endif
  @endforeach
@endsection
```

```blade
{{-- pagination in the all-posts template --}}
@if(isset($currentPage))
  @foreach(range(1, $totalPages) as $page)
    <a href="/{{ $config->get('posts.prefix') }}{{ $page == 1 ? '' : '/page/'.$page }}">{{ $page }}</a>
  @endforeach
@endif
```

## Gotchas

- **Undefined variables don't break the page**: the value prints as empty and the build reports a site warning with the template's path (see [diagnostics.md](diagnostics.md)). Guard optional keys with `isset($x)` or `$x ?? ''`.
- `{{ $x or 'default' }}` is a 5.2 echo default: it prints `'default'` when `$x` is not set, and it works only when the echo starts with a variable. `{{ $x ?? 'default' }}` does the same in plain PHP.
- A directive right after a letter or digit is text: `Total@if(...)` prints as written. Put a space or newline before `@`.
- `@isset` and `@switch` are text, not directives. Use `@if(isset(...))` and `@if`/`@elseif`.
- `@empty(...)` works only as part of `@forelse`; on its own it breaks the view. Use `@if(empty(...))`.
- `@lang`, `@choice`, `@can` and `@inject` need the Laravel framework and fail with `Call to undefined function app()`.
- A page key named `config` is hidden by `$config`. A key named `flatblogImages` hides the image helper.
- Category pages list their posts in folder order, not by date (a known bug kept for compatibility). Sort in the template: `@foreach(collect($posts)->sortByDesc(function ($p) { return $p->date; }) as $post)`.
- A template saved twice within one second is still picked up by the next build.
