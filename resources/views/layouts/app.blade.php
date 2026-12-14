<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'ARTEMIS · Acceso al sistema')</title>
    @vite('resources/sass/app.scss')
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome-free/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/artemis.css') }}?v={{ filemtime(public_path('css/artemis.css')) }}">
</head>
<body class="artemis-ui auth-page @yield('auth-variant')">
    <div class="auth-shell">
        <section class="auth-intro" aria-labelledby="auth-title">
            <div class="auth-brand-surface">
                <a class="auth-brand" href="{{ route('login') }}" aria-label="ARTEMIS, inicio de sesión">
                    <img src="{{ asset('imagenes/Logo_pequeño.png') }}" alt="ARTEMIS">
                </a>
            </div>
            <div class="auth-intro-copy">
                <h1 id="auth-title">SISTEMA INTEGRADO DE GESTIÓN DE PROYECTOS DOCTRINARIOS</h1>
                <p class="auth-description">Planifica, coordina y consulta el avance de cada fase del proceso doctrinario.</p>
                <img class="auth-cover" src="{{ asset('imagenes/Logo de portada.png') }}" alt="Identidad institucional ARTEMIS con mapa y escena militar">
                <ul class="auth-phases" aria-label="Fases del proceso">
                    @hasSection('auth-variant')
                        <li><i class="fas fa-calendar-alt" aria-hidden="true"></i>Planificación</li>
                        <li><i class="fas fa-search" aria-hidden="true"></i>Investigación</li>
                        <li><i class="fas fa-flask" aria-hidden="true"></i>Experimentación</li>
                        <li><i class="fas fa-layer-group" aria-hidden="true"></i>Edición</li>
                        <li><i class="fas fa-users" aria-hidden="true"></i>CGFT</li>
                    @else
                        <li>Planificación</li><li>Investigación</li><li>Experimentación</li><li>Edición</li><li>CGFT</li>
                    @endif
                </ul>
            </div>
        </section>
        <main class="auth-content">
            <div class="auth-form-wrap">@yield('content')</div>
        </main>
    </div>
    @include('partials.alert-modal')
</body>
</html>
