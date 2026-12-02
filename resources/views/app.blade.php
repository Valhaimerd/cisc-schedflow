<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="description" content="Explore the CISC building and its rooms at Central Mindanao University.">
        <meta name="theme-color" content="#f1f6ef">
        <script>
            (() => {
                let saved;
                try { saved = localStorage.getItem("schedflow.theme"); } catch {}
                if (saved === "light" || saved === "dark") document.documentElement.dataset.theme = saved;
                const dark = document.documentElement.dataset.theme
                    ? saved === "dark" : matchMedia("(prefers-color-scheme: dark)").matches;
                document.querySelector('meta[name="theme-color"]').content = dark ? "#151617" : "#f1f6ef";
            })();
        </script>
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="icon" href="/icon-192.png" type="image/png">
        <title inertia>CISC SchedFlow</title>
        @vite('resources/js/app.ts')
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
