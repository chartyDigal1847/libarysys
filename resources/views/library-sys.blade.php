<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>LibrarySys - Library Management System</title>

    <link rel="stylesheet" href="{{ asset('css/library-sys.css') }}?v={{ file_exists(public_path('css/library-sys.css')) ? filemtime(public_path('css/library-sys.css')) : 1 }}">
    <link rel="stylesheet" href="{{ asset('css/deoris-module-theme.css') }}?v={{ file_exists(public_path('css/deoris-module-theme.css')) ? filemtime(public_path('css/deoris-module-theme.css')) : 1 }}">
    <link rel="stylesheet" href="{{ asset('css/library-sys-entryease.css') }}?v={{ file_exists(public_path('css/library-sys-entryease.css')) ? filemtime(public_path('css/library-sys-entryease.css')) : 1 }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <script>
        // ── Module configuration injected from Laravel config ──────────────────
        // This module's own origin — used for API calls
        window.LIBRARY_SYS_API_BASE = "";

        // The portal that embeds this module — used for SSO postMessage origin check
        window.PORTAL_ORIGIN = "{{ config('app.portal_url') }}";

        // How long to wait for the portal's SSO_TOKEN before showing an error
        window.SSO_TIMEOUT_MS = 8000;

        // Standardized mode: module backend validates token with DEORIS.
        window.DEORIS_SSO_MODE = "module";
    </script>
</head>
<body>

{{-- Root container — the ONLY static HTML element --}}
<div id="library-sys-root" style="min-height:100vh; display:flex; align-items:center; justify-content:center; background:#F4F6F9;">

    {{-- Loader — visible by default, hidden after SSO + data load --}}
    <div id="library-sys-loader" style="display:flex; flex-direction:column; align-items:center; gap:16px;">
        <div style="width:52px; height:52px; border-radius:50%; border:4px solid rgba(114,47,55,.15); border-top-color:#722F37; animation:lspin .8s linear infinite;"></div>
        <p style="color:#722F37; font-weight:700; font-size:15px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif; letter-spacing:.2px;">Loading LibrarySys...</p>
        {{-- Error message — hidden by default, shown if SSO or API fails --}}
        <p id="library-sys-loader-error" style="color:#dc2626; font-size:13px; display:none; max-width:380px; text-align:center; font-family:'Inter',sans-serif;"></p>
    </div>

</div>

<style>
    @keyframes lspin { to { transform: rotate(360deg); } }
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
</style>

{{-- module-bridge.js MUST load BEFORE the main app script --}}
<script src="{{ rtrim(config('app.portal_url', 'https://deoris.test'), '/') }}/module-bridge.js"></script>
<script src="{{ asset('js/library-sys.js') }}?v={{ file_exists(public_path('js/library-sys.js')) ? filemtime(public_path('js/library-sys.js')) : 1 }}"></script>

</body>
</html>
