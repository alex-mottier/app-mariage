<!DOCTYPE html>
<html lang="{{ $ogLocale }}">
    <head>
        @include('partials.head-base', ['guest' => true])

        {{-- Aperçu d'un lien (S1) : générique, prénoms des mariés seulement (GuestHeadComposer). --}}
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $ogTitle }}">
        <meta property="og:description" content="{{ $ogDescription }}">
        <meta property="og:locale" content="{{ $ogLocale }}">

        @viteReactRefresh
        @vite(['resources/css/guest.css', 'resources/js/guest.tsx', "resources/js/guest/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
