<!DOCTYPE html>
<html lang="{{ $language ?? str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: #faf8f5;
            }

            html.dark {
                background-color: #131211;
            }
        </style>

        @if (($theme ?? '') !== '')
            {{-- Not escaped: App\Theme makes it from its own constants and from colours it has parsed. --}}
            <style>{!! $theme !!}</style>
        @endif

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @isset($fonts)
            {{ $fonts }}
        @else
            {{-- The panel shows any theme in its previews. A browser only downloads the fonts that a text uses. --}}
            @fonts
        @endisset

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            {{-- Same markup as <Head> in the browser, which replaces these: crawlers may not run JavaScript. --}}
            <title>{{ $title ?? config('app.name', 'Laravel') }}</title>
            @if (($description ?? '') !== '')
                <meta name="description" content="{{ $description }}" data-inertia="description">
            @endif
        </x-inertia::head>
        {{-- Outside the head of Inertia, so that they are the same with and without server-side rendering. --}}
        @if ($noindex ?? false)
            <meta name="robots" content="noindex">
        @endif
        @isset($share)
            <link rel="canonical" href="{{ $share['url'] }}">
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="{{ $share['site'] }}">
            <meta property="og:url" content="{{ $share['url'] }}">
            <meta property="og:title" content="{{ $share['title'] }}">
            <meta name="twitter:card" content="{{ $share['image'] === null ? 'summary' : 'summary_large_image' }}">
            <meta name="twitter:title" content="{{ $share['title'] }}">
            @if (($description ?? '') !== '')
                <meta property="og:description" content="{{ $description }}">
                <meta name="twitter:description" content="{{ $description }}">
            @endif
            @if ($share['image'] !== null)
                <meta property="og:image" content="{{ App\Site::url($share['image']->src()) }}">
                <meta property="og:image:type" content="{{ $share['image']->mime_type }}">
                <meta property="og:image:width" content="{{ $share['image']->width }}">
                <meta property="og:image:height" content="{{ $share['image']->height }}">
                <meta name="twitter:image" content="{{ App\Site::url($share['image']->src()) }}">
                @if (($share['image']->alt ?? '') !== '')
                    <meta property="og:image:alt" content="{{ $share['image']->alt }}">
                    <meta name="twitter:image:alt" content="{{ $share['image']->alt }}">
                @endif
            @endif
        @endisset
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
