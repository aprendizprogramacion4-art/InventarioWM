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
            @if ($errors->any())
                <div class="error-box" role="alert" tabindex="-1" data-error-summary>
                    @foreach (array_unique($errors->all()) as $message)
                        <div>{{ $message }}</div>
                    @endforeach
                </div>
            @endif
            <form method="POST" action="{{ route('login.store') }}" class="form-stack">
                @csrf
                <x-wm.field label="Usuario" for="login-username" :required="true">
                    <input class="wm-control" id="login-username" name="username" value="{{ is_string(old('username')) ? old('username') : '' }}" required maxlength="100" autocomplete="username" autocapitalize="none" spellcheck="false">
                </x-wm.field>
                <x-wm.field label="Contraseña" for="login-password" :required="true">
                    <input class="wm-control" id="login-password" type="password" name="password" required maxlength="255" autocomplete="current-password">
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
