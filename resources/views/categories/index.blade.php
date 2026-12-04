@extends('layouts.app')
@section('title', 'Categorías | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><p class="eyebrow font-mono tracking-[0.12em]">Administración / Catálogo</p><h1>Categorías</h1><p class="muted text-wm-muted">Organiza los productos con categorías consistentes.</p></div>
    <x-wm.button href="{{ route('dashboard') }}" variant="outline">Volver al inventario</x-wm.button>
</section>

<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">
    <x-wm.panel class="panel-form">
        <div class="panel-heading mb-5 flex items-center gap-3"><div class="panel-heading-icon">＋</div><div><p class="eyebrow font-mono tracking-[0.12em]">Nuevo registro</p><h2>Crear categoría</h2></div></div>
        <form method="POST" action="{{ route('categories.store') }}" class="form-stack grid gap-4">
            @csrf
            <x-wm.field label="Nombre" for="category-name" :required="true" :error="$errors->first('name')">
                <input class="wm-control" id="category-name" name="name" value="{{ old('name') }}" maxlength="100" required placeholder="Ej. Abarrotes" @if ($errors->has('name')) aria-invalid="true" aria-describedby="category-name-error" @endif>
            </x-wm.field>
            <x-wm.field label="Descripción (opcional)" for="category-description" :error="$errors->first('description')">
                <input class="wm-control" id="category-description" name="description" value="{{ old('description') }}" maxlength="255" @if ($errors->has('description')) aria-invalid="true" aria-describedby="category-description-error" @endif>
            </x-wm.field>
            <x-wm.button type="submit" variant="dark">Guardar categoría</x-wm.button>
        </form>
    </x-wm.panel>

    <x-wm.panel class="panel-table">
        <div class="section-heading mb-5 flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end"><div><p class="eyebrow font-mono tracking-[0.12em]">Catálogo disponible</p><h2>Categorías registradas</h2><p class="muted section-subtitle text-wm-muted">{{ $categories->count() }} categorías</p></div></div>
        <div class="table-scroll max-w-full overflow-x-auto rounded-xl border border-wm-border bg-wm-panel"><table>
            <thead><tr><th>Nombre</th><th>Descripción</th><th>Productos</th><th>Acción</th></tr></thead>
            <tbody>
                @forelse ($categories as $category)
                    <tr>
                        <td><strong>{{ $category->name }}</strong></td>
                        <td>{{ $category->description ?: '—' }}</td>
                        <td>{{ $category->products_count }}</td>
                        <td class="actions flex flex-wrap items-center gap-3"><a href="{{ route('categories.edit', $category) }}">Editar</a><form method="POST" action="{{ route('categories.destroy', $category) }}" onsubmit="return confirm('¿Eliminar esta categoría?')">@csrf @method('DELETE')<button class="text-danger" type="submit">Eliminar</button></form></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">No hay categorías registradas.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </x-wm.panel>
</div>
@endsection
