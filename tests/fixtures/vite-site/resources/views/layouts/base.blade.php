<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>@yield('title') | {{ $config->get('site-name') }}</title>
    @vite(['resources/assets/css/style.css', 'resources/assets/js/app.js'])
    <!-- Literal text, not the directive: http://localhost:5173/@vite/client -->
</head>
<body>
    <nav><a href="/">Home</a> <a href="/about">About</a> <a href="/blog">Blog</a></nav>
    <main>
        @yield('content')
    </main>
</body>
</html>
