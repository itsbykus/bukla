{{-- PayTR's return lands inside its iframe: move the whole page back to the tenant's page. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="robots" content="noindex"><title>{{ config('bukla.name') }}</title></head>
<body>
<script>window.top.location.replace(@js($url));</script>
<noscript><a href="{{ $url }}" target="_top">{{ $url }}</a></noscript>
</body>
</html>
