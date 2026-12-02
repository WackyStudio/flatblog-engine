<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>@yield('title') | {{ $config->get('site-name') }}</title>
    @yield('meta')
    <link rel="stylesheet" href="/css/site.css">
</head>
<body>
    @include('partials.nav')
    <main>
        @yield('content')
    </main>
    <footer>{{ $config->get('site-name') }} &middot; {{ $config->get('site-domain') }}</footer>
</body>
</html>
