<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset(\App\Support\Brand::get('favicon')) }}" type="{{ \App\Support\Brand::get('favicon_type') }}">
    @vite([\App\Support\Brand::get('css'), 'resources/js/app.js'])
</head>
<body class="auth-page">
<main class="auth-card card">
    <div class="card-body">
        <div class="auth-brand">
            @php([$logoWidth, $logoHeight] = \App\Support\Brand::get('logo_size'))
            <img src="{{ asset(\App\Support\Brand::get('logo')) }}" alt="{{ \App\Support\Brand::get('logo_alt') }}" width="{{ $logoWidth }}" height="{{ $logoHeight }}">
        </div>
        <h1 class="h5 text-center mb-4">@yield('title')</h1>

        @if (session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif

        @yield('content')
    </div>
</main>
</body>
</html>
