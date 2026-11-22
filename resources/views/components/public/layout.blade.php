<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @isset($description)<meta name="description" content="{{ $description }}">@endisset
    @include('partials.app-icons')
    @vite('resources/css/app.css')
    @livewireStyles
</head>
<body class="min-h-screen">
    {{ $slot }}
    @livewireScripts
</body>
</html>
