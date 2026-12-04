@extends('layouts.app')
@section('title', 'Categorías | Inventario WM')
@section('content')
<section class="page-heading flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div><p class="eyebrow font-mono tracking-[0.12em]">Administración / Catálogo</p><h1>Categorías</h1><p class="muted text-wm-muted">Organiza los productos con categorías consistentes.</p></div>
    <a class="button button-outline wm-action" href="{{ route('dashboard') }}">Volver al inventario</a>
</section>

<div class="columns operation-grid grid grid-cols-1 gap-5 xl:grid-cols-2">
    <section class="panel panel-form rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
        <div class="panel-heading mb-5 flex items-center gap-3"><div class="panel-heading-icon">＋</div><div><p class="eyebrow font-mono tracking-[0.12em]">Nuevo registro</p><h2>Crear categoría</h2></div></div>
        <form method="POST" action="{{ route('categories.store') }}" class="form-stack grid gap-4">
            @csrf
            <label>Nombre<input class="wm-control" name="name" value="{{ old('name') }}" maxlength="100" required placeholder="Ej. Abarrotes"></label>
            <label>Descripción <span class="muted text-wm-muted">(opcional)</span><input class="wm-control" name="description" value="{{ old('description') }}" maxlength="255"></label>
            <button class="button button-dark wm-action" type="submit">Guardar categoría</button>
        </form>
    </section>

    <section class="panel panel-table rounded-2xl border border-wm-border bg-wm-panel shadow-lg shadow-black/10 p-5 sm:p-6">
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
    </section>
</div>
@endsection
