@extends('layouts.app')
@section('title', 'Iniciar sesión | Inventario WM')
@section('content')
<div class="public-layout">
    <section class="public-access" aria-labelledby="access-title">
        <div class="public-access-head">
            <div class="workspace-brand public-brand">
                <span class="workspace-logo" aria-hidden="true">W</span>
                <span>Inventario <strong>WM</strong></span>
            </div>
            <x-wm.theme-picker />
        </div>

        <div class="public-form">
            <h1 id="access-title">Inicia sesión</h1>
            <p>Entra para gestionar el inventario de tu negocio.</p>
            @if ($errors->any())
                <div class="error-box" role="alert">Revisa los datos de acceso.</div>
            @endif
            <form method="POST" action="{{ route('login.store') }}" class="form-stack">
                @csrf
                <x-wm.field label="Usuario" for="login-username" :required="true" :error="$errors->first('username')">
                    <input class="wm-control" id="login-username" name="username" value="{{ old('username') }}" required maxlength="100" autocomplete="username" @if ($errors->has('username')) aria-invalid="true" aria-describedby="login-username-error" @endif>
                </x-wm.field>
                <x-wm.field label="Contraseña" for="login-password" :required="true" :error="$errors->first('password')">
                    <input class="wm-control" id="login-password" type="password" name="password" required maxlength="255" autocomplete="current-password" @if ($errors->has('password')) aria-invalid="true" aria-describedby="login-password-error" @endif>
                </x-wm.field>
                <button class="button button-orange" type="submit">Entrar <span aria-hidden="true">→</span></button>
            </form>
            <p class="public-help">¿Necesitas acceso? Contacta a la persona que administra el inventario de tu negocio.</p>
        </div>
    </section>

    <section class="public-feature" aria-labelledby="feature-title">
        <img src="{{ asset('images/inventario.webp') }}" width="970" height="646" alt="">
        <div class="public-feature-copy">
            <h2 id="feature-title">Un inventario para cualquier negocio</h2>
            <p>Consulta lo que tienes, registra lo que entra y sale, y detecta cuándo necesitas reponer productos, materiales o equipos.</p>
        </div>
    </section>
</div>
@endsection
