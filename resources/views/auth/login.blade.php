@extends('layouts.app')
@section('title', 'Iniciar sesión | Inventario WM')
@section('content')
<div class="public-layout">
    <section class="public-access" aria-labelledby="access-title">
        <div class="public-access-head">
            <div class="workspace-brand public-brand">
                <span class="workspace-logo" aria-hidden="true"></span>
                <span>Inventario <strong>WM</strong></span>
            </div>
            <x-wm.theme-picker />
        </div>

        <div class="public-form">
            <h1 id="access-title">Inicia sesión</h1>
            <p>Usa la cuenta que te asignó el administrador.</p>
            @if ($errors->any() && $errors->first('username') !== 'Usuario deshabilitado.')
                <div class="error-box" role="alert">Revisa los datos de acceso.</div>
            @endif
            @if ($errors->first('username') === 'Usuario deshabilitado.')
                <div class="error-box" role="alert">Usuario deshabilitado.</div>
            @endif
            <form method="POST" action="{{ route('login.store') }}" class="form-stack">
                @csrf
                <x-wm.field label="Usuario" for="login-username" :required="true" :error="$errors->first('username') === 'Usuario deshabilitado.' ? null : $errors->first('username')">
                    <input class="wm-control" id="login-username" name="username" value="{{ old('username') }}" required maxlength="100" autocomplete="username" @if ($errors->has('username') && $errors->first('username') !== 'Usuario deshabilitado.') aria-invalid="true" aria-describedby="login-username-error" @endif>
                </x-wm.field>
                <x-wm.field label="Contraseña" for="login-password" :required="true" :error="$errors->first('password')">
                    <input class="wm-control" id="login-password" type="password" name="password" required maxlength="255" autocomplete="current-password" @if ($errors->has('password')) aria-invalid="true" aria-describedby="login-password-error" @endif>
                </x-wm.field>
                <button class="button button-orange" type="submit">Entrar</button>
            </form>
            <p class="public-help">Si olvidaste tu contraseña, pide al administrador que restablezca tu acceso.</p>
        </div>
    </section>

    <div class="public-feature">
        <img src="{{ asset('images/inventario.webp') }}" width="970" height="646" alt="">
    </div>
</div>
@endsection
