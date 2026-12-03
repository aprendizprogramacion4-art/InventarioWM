@extends('layouts.app')
@section('title', 'Editar categoría | Inventario WM')
@section('content')
<section class="page-heading">
    <div>
        <p class="eyebrow">Administración / Catálogo</p>
        <h1>Editar categoría</h1>
        <p class="muted">Actualiza el nombre o la descripción sin perder los productos relacionados.</p>
    </div>
    <a class="button button-outline" href="{{ route('categories.index') }}"><span aria-hidden="true">←</span> Volver a categorías</a>
</section>

<section class="panel form-panel edit-panel">
    <div class="panel-heading">
        <div class="panel-heading-icon">✎</div>
        <div>
            <p class="eyebrow">Ficha de categoría</p>
            <h2>{{ $category->name }}</h2>
        </div>
    </div>
    <form method="POST" action="{{ route('categories.update', $category) }}" class="form-grid edit-form">
        @csrf
        @method('PUT')
        <label>
            Nombre de la categoría
            <input name="name" value="{{ old('name', $category->name) }}" maxlength="100" required>
        </label>
        <label>
            Descripción
            <input name="description" value="{{ old('description', $category->description) }}" maxlength="255" placeholder="Descripción opcional">
        </label>
        <div class="stock-note">
            <span>Productos asociados</span>
            <strong>{{ $productsCount }} <small>productos</small></strong>
            <p>Al cambiar el nombre, también se actualizará la categoría visible en las fichas de estos productos y en los reportes.</p>
        </div>
        <div class="form-actions">
            <button class="button button-dark" type="submit">Guardar cambios <span aria-hidden="true">↗</span></button>
            <a class="button quiet" href="{{ route('categories.index') }}">Cancelar</a>
        </div>
    </form>
</section>
@endsection
