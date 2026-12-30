@extends('layouts.app')
@section('title', 'Iniciar sesión | Inventario WM')
@section('content')
<div class="public-layout">
    <div class="public-feature">
        <div class="workspace-brand">
            <span class="workspace-logo" aria-hidden="true"></span>
            <span>Inventario <strong>WM</strong></span>
        </div>
        <img src="{{ asset('images/pallet.svg') }}" width="640" height="540" alt="">
    </div>
    <section class="public-access" aria-labelledby="access-title">
        <div class="public-access-head"><x-wm.theme-picker /></div>
        <div class="public-form">
            <h1 id="access-title">Inicia sesión</h1>
            <p>Escribe tu usuario y contraseña para entrar al inventario.</p>
            @if ($errors->any())
                <div class="error-box" role="alert" tabindex="-1" data-error-summary>
                    @foreach (array_unique($errors->all()) as $message)
                        <div>{{ $message }}</div>
                    @endforeach
                </div>
            @endif
            <form method="POST" action="{{ route('login.store') }}" class="form-stack">
                @csrf
                <x-wm.field label="Usuario" for="login-username">
                    <input class="wm-control" id="login-username" name="username" value="{{ is_string(old('username')) ? old('username') : '' }}" required maxlength="100" autocomplete="username" autocapitalize="none" spellcheck="false">
                </x-wm.field>
                <x-wm.field label="Contraseña" for="login-password">
                    <div class="password-field">
                        <input class="wm-control" id="login-password" type="password" name="password" required maxlength="255" autocomplete="current-password">
                        <button type="button" aria-controls="login-password" aria-pressed="false" aria-label="Mostrar contraseña" data-password-toggle hidden>
                            <x-wm.icon name="eye" />
                            <x-wm.icon name="eye-off" />
                        </button>
                    </div>
                </x-wm.field>
                @if (App\Services\AdminOtp::enabled())
                    <x-wm.field label="Código del autenticador" for="login-otp" hint="Solo para la cuenta de administración.">
                        <input class="wm-control" id="login-otp" name="otp" type="text" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6">
                    </x-wm.field>
                @endif
                <button class="button button-orange" type="submit">Entrar <x-wm.icon name="arrow-right" /></button>
            </form>
            <p class="public-help"><strong>¿Olvidaste tu contraseña?</strong> Pide al administrador que la restablezca.</p>
        </div>
    </section>

</div>
@endsection
