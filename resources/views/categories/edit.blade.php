@extends('layouts.app')
@section('title', 'Editar categoría | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="eyebrow font-mono tracking-[0.12em]">Administración / Catálogo</p>
        <h1>Editar categoría</h1>
        <p class="muted text-wm-muted">Actualiza el nombre o la descripción sin perder los productos relacionados.</p>
    </div>
    <a class="button button-outline wm-action" href="{{ route('categories.index') }}"><span aria-hidden="true">←</span> Volver a categorías</a>
</section>

<section class="panel form-panel edit-panel rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 max-w-4xl p-5 sm:p-7">
    <div class="panel-heading mb-5 flex items-center gap-3">
        <div class="panel-heading-icon">✎</div>
        <div>
            <p class="eyebrow font-mono tracking-[0.12em]">Ficha de categoría</p>
            <h2>{{ $category->name }}</h2>
        </div>
    </div>
    <form method="POST" action="{{ route('categories.update', $category) }}" class="form-grid edit-form grid grid-cols-1 gap-4 sm:grid-cols-2">
        @csrf
        @method('PUT')
        <x-wm.field label="Nombre de la categoría" for="edit-category-name" :required="true" :error="$errors->first('name')">
            <input class="wm-control" id="edit-category-name" name="name" value="{{ old('name', $category->name) }}" maxlength="100" required @if ($errors->has('name')) aria-invalid="true" aria-describedby="edit-category-name-error" @endif>
        </x-wm.field>
        <x-wm.field label="Descripción" for="edit-category-description" :error="$errors->first('description')">
            <input class="wm-control" id="edit-category-description" name="description" value="{{ old('description', $category->description) }}" maxlength="255" placeholder="Descripción opcional" @if ($errors->has('description')) aria-invalid="true" aria-describedby="edit-category-description-error" @endif>
        </x-wm.field>
        <div class="stock-note rounded-xl border border-wm-border bg-wm-panel-soft p-4">
            <span>Productos asociados</span>
            <strong>{{ $productsCount }} <small>productos</small></strong>
            <p>Al cambiar el nombre, también se actualizará la categoría visible en las fichas de estos productos y en los reportes.</p>
        </div>
        <div class="form-actions flex flex-wrap items-center gap-3 pt-2">
            <button class="button button-dark wm-action" type="submit">Guardar cambios <span aria-hidden="true">↗</span></button>
            <a class="button quiet wm-action" href="{{ route('categories.index') }}">Cancelar</a>
        </div>
    </form>
</section>
@endsection
