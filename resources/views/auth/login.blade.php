@extends('layouts.app')
@section('title', 'Ingreso | Inventario WM')
@section('content')
<div class="login-layout grid overflow-hidden rounded-2xl border border-wm-border bg-wm-panel shadow-2xl shadow-black/20">
    <section class="login-story relative isolate flex flex-col justify-between overflow-hidden bg-gradient-to-br from-[#1d2a22] via-[#18211c] to-[#101512] p-7 text-wm-text sm:p-10">
        <div class="login-brand-lockup"><span class="brand-mark login-symbol" aria-hidden="true"><span>W</span><i></i></span><span>INVENTARIO <b>WM</b></span></div>
        <div class="login-story-copy"><p class="eyebrow eyebrow-light"><span class="eyebrow-dot"></span> Gestión simple, todos los días</p><h1 class="text-4xl font-extrabold leading-none tracking-tight text-wm-text sm:text-5xl">Menos vueltas.<br><em class="text-wm-orange-strong not-italic">Más claridad.</em></h1><p>Tu tienda tiene mucho que mover. Aquí tienes una forma sencilla de mantenerlo todo en su sitio.</p></div>
        <div class="login-story-foot"><span>CONTROL DE EXISTENCIAS</span><span>01 — 03</span></div>
        <div class="login-art" aria-hidden="true"><div class="login-art-ring"></div><div class="login-art-box"></div><div class="login-art-box small-box"></div><span>WM</span></div>
    </section>
    <section class="login-side flex flex-col justify-between bg-wm-panel p-6 sm:p-10">
        <div class="login-panel mx-auto grid w-full max-w-md content-center gap-3">
            <p class="eyebrow">Qué bueno tenerte de vuelta</p>
            <h2 class="text-3xl font-extrabold tracking-tight text-wm-text">Inicia sesión</h2>
            <p class="muted">Ingresa tus datos para continuar con el inventario.</p>
            <form method="POST" action="{{ route('login.store') }}" class="form-stack mt-5 gap-4">
                @csrf
                <x-wm.field label="Usuario" for="login-username" :required="true" hint="Escribe el nombre de usuario que te asignaron." :error="$errors->first('username')">
                    <input class="wm-control" id="login-username" name="username" value="{{ old('username') }}" required maxlength="100" autocomplete="username" autofocus placeholder="Ej. usuario.tienda" @if ($errors->has('username')) aria-invalid="true" aria-describedby="login-username-hint login-username-error" @else aria-describedby="login-username-hint" @endif>
                </x-wm.field>
                <x-wm.field label="Contraseña" for="login-password" :required="true" hint="Introduce tu contraseña de acceso." :error="$errors->first('password')">
                    <input class="wm-control" id="login-password" type="password" name="password" required autocomplete="current-password" placeholder="Tu contraseña" @if ($errors->has('password')) aria-invalid="true" aria-describedby="login-password-hint login-password-error" @else aria-describedby="login-password-hint" @endif>
                </x-wm.field>
                <button class="button button-dark wm-action mt-2 w-full" type="submit">Entrar al inventario <span aria-hidden="true">↗</span></button>
            </form>
            <p class="small muted">El acceso está protegido. Las credenciales se configuran localmente.</p>
        </div>
        <div class="login-side-note"><span>INVENTARIO WM</span><span>ORDEN PARA TU NEGOCIO <b>✳</b></span></div>
    </section>
</div>
@endsection
