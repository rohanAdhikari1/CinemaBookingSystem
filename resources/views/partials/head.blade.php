<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">

<title>{{ isset($title) ? $title.' - ' : '' }}{{ config('app.name') }}</title>
@if (filled($description ?? null))
    <meta name="description" content="{{ $description }}">
@endif

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts
@vite('resources/css/app.css')
