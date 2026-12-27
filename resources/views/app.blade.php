<!DOCTYPE html>
<html lang="{{ $language ?? str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark']) @if (in_array($appearance ?? null, ['light', 'dark'], true)) style="color-scheme: {{ $appearance }}" @endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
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

        @if (($lead ?? null) !== null)
            {{-- Without server-side rendering the browser would learn of it only when React runs. --}}
            @if ($lead['srcset'] === '')
                <link rel="preload" as="image" href="{{ $lead['src'] }}" fetchpriority="high">
            @else
                <link rel="preload" as="image" imagesrcset="{{ $lead['srcset'] }}" imagesizes="{{ $lead['sizes'] }}" fetchpriority="high">
            @endif
        @endif

        @foreach ($code ?? [] as $file)
            <link rel="modulepreload" href="{{ $file }}">
        @endforeach

        @if (($icon ?? null) !== null)
            <link rel="icon" href="{{ App\MediaVariants::iconSrc($icon, 48) }}">
            <link rel="apple-touch-icon" href="{{ App\MediaVariants::iconSrc($icon, 180) }}">
        @else
            <link rel="icon" href="/favicon.ico" sizes="any">
            <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @endif
        @foreach (array_filter($verification ?? [], is_string(...)) as $name => $value)
            <meta name="{{ $name }}" content="{{ $value }}">
        @endforeach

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
            @foreach ($alternates ?? [] as $tag => $path)
                <link rel="alternate" hreflang="{{ $tag }}" href="{{ App\Site::url($path) }}">
            @endforeach
            @foreach ($head['feeds'] as $path => $name)
                <link rel="alternate" type="application/rss+xml" title="{{ $name }}" href="{{ App\Site::url($path) }}">
            @endforeach
            @foreach ($head['properties'] as $property => $content)
                <meta property="{{ $property }}" content="{{ $content }}">
            @endforeach
            <meta property="og:site_name" content="{{ $share['site'] }}">
            @if ($share['locale'] !== null)
                <meta property="og:locale" content="{{ $share['locale'] }}">
            @endif
            <meta property="og:url" content="{{ $share['url'] }}">
            <meta property="og:title" content="{{ $share['title'] }}">
            <meta name="twitter:card" content="{{ $share['image'] === null ? 'summary' : 'summary_large_image' }}">
            <meta name="twitter:title" content="{{ $share['title'] }}">
            @if (($description ?? '') !== '')
                <meta property="og:description" content="{{ $description }}">
                <meta name="twitter:description" content="{{ $description }}">
            @endif
            @if ($share['image'] !== null)
                {{-- The JPEG made for this, or the original when there is none. --}}
                @php($copy = $share['image']->share ?: null)
                <meta property="og:image" content="{{ $share['image']->shareUrl() }}">
                <meta property="og:image:type" content="{{ $copy === null ? $share['image']->mime_type : 'image/jpeg' }}">
                <meta property="og:image:width" content="{{ $copy['width'] ?? $share['image']->width }}">
                <meta property="og:image:height" content="{{ $copy['height'] ?? $share['image']->height }}">
                <meta name="twitter:image" content="{{ $share['image']->shareUrl() }}">
                @if (($share['image']->alt ?? '') !== '')
                    <meta property="og:image:alt" content="{{ $share['image']->alt }}">
                    <meta name="twitter:image:alt" content="{{ $share['image']->alt }}">
                @endif
            @endif
        @endisset
        @isset($structuredData)
            {{-- Not escaped: App\StructuredData encodes it so that no text can close the tag. --}}
            <script type="application/ld+json">{!! $structuredData !!}</script>
        @endisset
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
