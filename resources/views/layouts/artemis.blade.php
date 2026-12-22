<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'ARTEMIS') · ARTEMIS</title>
    @vite('resources/sass/app.scss')
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome-free/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/artemis.css') }}?v={{ filemtime(public_path('css/artemis.css')) }}">
    @stack('styles')
</head>
<body class="artemis-ui @yield('page-class')">
<a class="skip-link" href="#main">Ir al contenido</a>
<aside class="app-sidebar" id="app-sidebar" aria-label="Menú principal" aria-hidden="false">
    <a class="app-brand" href="{{ route('welcome') }}"><img class="app-brand-logo" src="{{ asset('imagenes/Logo_pequeño.png') }}" alt="ARTEMIS"></a>
    <div class="nav-caption">ESPACIO DE TRABAJO</div>
    <nav id="app-sidebar-nav" aria-label="Navegación principal">
        @can('dashboard.view')<a @if(request()->routeIs('dashboard')) class="active" aria-current="page" @endif href="{{ route('dashboard') }}" aria-label="Panel general" title="Panel general"><i class="fas fa-chart-pie" aria-hidden="true"></i><span class="app-nav-label">Panel general</span></a>@endcan
        @can('dashboard.view')<a @if(request()->routeIs('dashboard.history')) class="active" aria-current="page" @endif href="{{ route('dashboard.history') }}" aria-label="Productividad histórica" title="Productividad histórica"><i class="fas fa-history" aria-hidden="true"></i><span class="app-nav-label">Productividad histórica</span></a>@endcan
        @can('dashboard.view')<a @if(request()->routeIs('dashboard.schedule')) class="active" aria-current="page" @endif href="{{ route('dashboard.schedule') }}" aria-label="Cronograma" title="Cronograma"><i class="fas fa-calendar-alt" aria-hidden="true"></i><span class="app-nav-label">Cronograma</span></a>@endcan
        @can('viewAny', App\Models\Manual::class)<a @if(request()->routeIs('manuals.*')) class="active" aria-current="page" @endif href="{{ route('manuals.index') }}" aria-label="Matriz de manuales" title="Matriz de manuales"><i class="fas fa-th" aria-hidden="true"></i><span class="app-nav-label">Matriz de manuales</span></a>@endcan
        @can('viewAny', App\Models\Manual::class)
            @if($navigationMaps->isNotEmpty())
                <details class="map-nav-group" @if(request()->routeIs('doctrinal-maps.*')) open @endif>
                    <summary title="Mapas doctrinarios"><i class="fas fa-map" aria-hidden="true"></i><span class="app-nav-label">Mapas doctrinarios</span></summary>
                    <div class="map-nav-links">
                        @foreach($navigationMaps as $navigationMap)
                            @php($activeMap = request()->routeIs('doctrinal-maps.*') && request()->route('map')?->id === $navigationMap->id)
                            <a href="{{ route('doctrinal-maps.show', $navigationMap->code) }}" @if($activeMap) class="active" aria-current="page" @endif title="{{ $navigationMap->name }}">
                                <span class="app-nav-label">{{ $navigationMap->name }}</span>
                            </a>
                        @endforeach
                    </div>
                </details>
            @endif
        @endcan
        @can('users.manage')<div class="nav-caption">ADMINISTRACIÓN</div><a @if(request()->routeIs('users.*')) class="active" aria-current="page" @endif href="{{ route('users.index') }}" aria-label="Usuarios y roles" title="Usuarios y roles"><i class="fas fa-users" aria-hidden="true"></i><span class="app-nav-label">Usuarios y roles</span></a>@endcan
        @if(auth()->user()->is_active && auth()->user()->hasRole('admin'))
            <a @if(request()->routeIs('catalog.*')) class="active" aria-current="page" @endif href="{{ route('catalog.index') }}" aria-label="Catálogo doctrinario" title="Catálogo doctrinario"><i class="fas fa-sitemap" aria-hidden="true"></i><span class="app-nav-label">Catálogo doctrinario</span></a>
        @endif
        @if(auth()->user()->is_active && auth()->user()->hasRole('admin'))<a @if(request()->routeIs('phase-durations.*')) class="active" aria-current="page" @endif href="{{ route('phase-durations.index') }}" aria-label="Plazos por fase" title="Plazos por fase"><i class="fas fa-clock" aria-hidden="true"></i><span class="app-nav-label">Plazos por fase</span></a>@endif
        @can('catalogs.manage')<a href="{{ route('members.index') }}" aria-label="Miembros de comités" title="Miembros de comités"><i class="fas fa-user-friends" aria-hidden="true"></i><span class="app-nav-label">Miembros de comités</span></a><a href="{{ route('militaryUnits.index') }}" aria-label="Unidades militares" title="Unidades militares"><i class="fas fa-building" aria-hidden="true"></i><span class="app-nav-label">Unidades militares</span></a>@endcan
    </nav>
    <div class="sidebar-foot"><span class="status-dot"></span> Control del proceso doctrinario<small>Planificar · Investigar · Publicar</small><small>V{{ config('release.number') }}</small></div>
</aside>
<button class="app-sidebar-backdrop" type="button" data-sidebar-backdrop aria-label="Cerrar menú" hidden></button>
<div class="app-workspace">
    <header class="app-topbar"><div class="app-topbar-start"><button class="app-sidebar-toggle" type="button" data-sidebar-toggle aria-controls="app-sidebar" aria-expanded="true" aria-label="Contraer menú" title="Contraer menú"><i class="fas fa-bars" aria-hidden="true"></i></button><span class="topbar-context">DEDMT <span>/</span> Sistema Integrado de Gestión de Proyectos Doctrinarios</span></div><details class="account user-menu" data-user-menu>
        <summary aria-label="Menú de usuario" aria-controls="user-menu-panel"><span class="avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><span class="account-identity">{{ auth()->user()->name }}<small>{{ auth()->user()->getRoleNames()->join(' · ') ?: 'Sin acceso' }}</small></span><i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
        <div class="user-menu-panel" id="user-menu-panel"><div class="user-menu-identity"><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->getRoleNames()->join(' · ') ?: 'Sin acceso' }}</small></div><form method="POST" action="{{ route('logout') }}">@csrf<button type="submit"><i class="fas fa-sign-out-alt" aria-hidden="true"></i> Cerrar sesión</button></form></div>
    </details></header>
    <main id="main" class="app-main">
        @yield('content')
    </main>
    <footer class="app-footer d-flex flex-wrap justify-content-between gap-2">
        <div>ARTEMIS</div>
        <div class="app-footer-credits fw-normal text-break">Dev by: Capt Cruz Bryan - Gestión: Tcrn EM Simbaña Gabriel</div>
    </footer>
</div>
@include('partials.alert-modal')
<script src="{{ asset('js/artemis-sidebar.js') }}?v={{ filemtime(public_path('js/artemis-sidebar.js')) }}" defer></script>
@if(request()->routeIs('manuals.index', 'manuals.newManual', 'manuals.editOneManual', 'dashboard.history'))
<script src="{{ asset('js/date-entry.js') }}?v={{ filemtime(public_path('js/date-entry.js')) }}" defer></script>
@endif
<script src="{{ asset('js/user-menu.js') }}?v={{ filemtime(public_path('js/user-menu.js')) }}" defer></script>
@stack('scripts')
<script src="{{ asset('js/filter-selects.js') }}?v={{ filemtime(public_path('js/filter-selects.js')) }}" defer></script>
</body>
</html>
