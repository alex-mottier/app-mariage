{{-- Tête commune aux trois entrées : méta, fond et thème sombre sans flash (back-office et admin seulement), icônes. Aucune ressource externe (C). --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

@if ($guest ?? false)
    {{-- Site du mariage : clair seulement (design.md §3), aucune classe `dark`. Fond = --background de theme-guest.css. --}}
    <style>
        html {
            background-color: oklch(1 0 0);
            color-scheme: light;
        }
    </style>
@else
    {{-- Back-office et admin : thème sombre sans flash (Faire-part, design.md §2). --}}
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

    {{-- Fond de la page avant le CSS : --background de theme-backoffice.css. --}}
    <style>
        html {
            background-color: oklch(0.99 0.003 345);
        }

        html.dark {
            background-color: oklch(0.16 0.008 330);
        }
    </style>
@endif

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

