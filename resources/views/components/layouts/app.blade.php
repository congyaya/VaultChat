<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="data:,">
    <title>{{ $title ?? 'VaultChat Compliance Messaging Hub' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <script>
        // Bootstrap data for the client-side real-time bridge.
        window.VaultChat = {
            authenticated: @json(auth()->check()),
            pollSeconds: @json(config('vaultchat.presence.sse_poll_fallback_seconds')),
            cursor: 0,
        };
    </script>
</head>
<body class="h-full">
    {{ $slot }}
    @livewireScripts
</body>
</html>
