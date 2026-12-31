<!doctype html>
<html lang="en-CA">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $meta['title'] }}</title>
<meta name="description" content="{{ $meta['description'] }}">
<meta property="og:title" content="{{ $meta['title'] }}"><meta property="og:description" content="{{ $meta['description'] }}"><meta property="og:image" content="{{ $meta['image'] }}">
@if($private)<meta name="robots" content="noindex">@endif
<meta name="theme-color" content="#C58B52">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="manifest" href="/site.webmanifest">
@viteReactRefresh
@vite(['resources/css/app.css', 'resources/js/main.tsx'])
</head>
<body><div id="root"></div><noscript>CRUMB &amp; CO. needs JavaScript to take orders. Please turn it on.</noscript></body>
</html>
