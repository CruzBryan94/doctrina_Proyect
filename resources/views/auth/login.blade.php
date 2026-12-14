@extends('layouts.app')
@section('auth-variant', 'artemis-login')

@section('content')
<section class="login-card" aria-labelledby="login-heading">
    <h2 id="login-heading">Iniciar sesión</h2>

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <div class="login-field">
            <label for="email">Correo electrónico</label>
            <div class="login-input">
                <i class="far fa-envelope" aria-hidden="true"></i>
                <input id="email" type="email" class="form-control @error('email') is-invalid @enderror"
                    name="email" value="{{ old('email') }}" required autocomplete="email" autofocus
                    @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror>
                @error('email')
                    <div id="login-email-error" class="invalid-feedback" role="alert">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="login-field">
            <label for="password">Contraseña</label>
            <div class="login-input">
                <i class="fas fa-lock" aria-hidden="true"></i>
                <input id="password" type="password" class="form-control @error('password') is-invalid @enderror"
                    name="password" required autocomplete="current-password"
                    @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror>
                @error('password')
                    <div id="login-password-error" class="invalid-feedback" role="alert">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="form-check login-remember">
            <input class="form-check-input" type="checkbox" name="remember" id="remember" {{ old('remember') ? 'checked' : '' }}>
            <label class="form-check-label" for="remember">Recordarme</label>
        </div>

        <button type="submit" class="btn btn-primary">Ingresar</button>
        <a href="{{ route('register') }}" class="login-register">Crear una cuenta</a>
    </form>
</section>
@endsection
