@extends('layouts.app')
@section('title', 'Importar productos | Inventario WM')
@section('content')
<nav class="wm-crumb" aria-label="Ruta de navegación"><x-wm.button :href="route('dashboard').'#productos'" variant="outline" size="sm"><x-wm.icon name="arrow-left" /> Inventario</x-wm.button> / Importar productos</nav>
<section class="panel wm-sheet">
    <h1>Productos desde Excel</h1>
    <x-wm.button :href="route('products.template')" variant="outline">Descargar plantilla Excel</x-wm.button>
    <p>Completa la plantilla desde la fila 2. Conserva sus encabezados y usa una categoría ya registrada.</p>
    <p>Copia hasta 50 filas de Excel sin los encabezados. Usa estas cinco columnas en orden.</p>
    <ol class="sheet-columns">
        <li>Código (SKU)</li><li>Nombre</li><li>Categoría existente</li><li>Cantidad inicial</li><li>Mínimo</li>
    </ol>
    <p>Usa formato de texto para conservar ceros a la izquierda del SKU. Los precios quedarán en cero hasta que los edites.</p>
    <form method="POST" action="{{ route('products.import') }}" enctype="multipart/form-data" class="form-stack">
        @csrf
        <label for="workbook">Subir libro Excel (.xlsx) · hasta 500 productos y 2 MB</label>
        <small>Usa una sola hoja sin fórmulas, con las columnas A a E. Puedes conservar los encabezados de la plantilla u omitirlos. Revisa los datos antes de confirmar.</small>
        <input id="workbook" class="wm-control" name="workbook" type="file" accept=".xlsx" required>
        <button type="submit" class="button button-outline">Revisar archivo Excel</button>
    </form>
    @if (!empty($issues))
        <div class="error-box" role="alert">
            <strong>No se guardó ningún producto.</strong>
            <ul>@foreach ($issues as $issue)<li>{{ $issue }}</li>@endforeach</ul>
        </div>
    @endif
    <form method="POST" action="{{ route('products.import') }}" class="form-stack">
        @csrf
        @if (!empty($bulk))<input type="hidden" name="bulk" value="1">@endif
        <label for="sheet">Pega las celdas aquí</label>
        <textarea class="wm-control" rows="6" id="sheet" name="sheet" maxlength="{{ !empty($bulk) ? 250000 : 25000 }}" required>{{ $source ?? '' }}</textarea>
        <button class="button button-outline" type="submit">Revisar filas</button>
    </form>
    @if (!empty($rows) && empty($issues))
        <section data-preview>
            <h2>Vista previa · {{ count($rows) }} productos</h2>
            <div class="table-scroll">
                <table>
                    <thead><tr><th>SKU</th><th>Nombre</th><th>Categoría</th><th>Cantidad</th><th>Mínimo</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                @foreach (['sku', 'name', 'category', 'stock', 'minimum_stock'] as $field)
                                    <td>{{ $row[$field] }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <form method="POST" action="{{ route('products.import') }}" data-confirm="Se crearán {{ count($rows) }} productos y sus entradas iniciales." data-action="Importar">
                @csrf
                @if ($bulk)<input type="hidden" name="bulk" value="1">@endif
                <textarea hidden name="sheet">{{ $source }}</textarea>
                <input type="hidden" name="approve" value="{{ $revision }}">
                <button class="button button-dark" type="submit">Importar filas revisadas</button>
            </form>
        </section>
    @endif
</section>
@endsection
