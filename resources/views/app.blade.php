<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="description" content="Explore the CISC building and its rooms at Central Mindanao University.">
        <meta name="theme-color" content="#18563f">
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
