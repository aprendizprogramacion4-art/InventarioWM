<dialog id="wm-tour" class="wm-dialog" aria-labelledby="tour-title">
    <div class="wm-dialog-head">
        <h2 id="tour-title">Guía rápida</h2>
        <button type="button" class="wm-close" aria-label="Cerrar guía" data-tour-close><x-wm.icon name="x" /></button>
    </div>
    <div aria-live="polite" aria-atomic="true">
        <p data-tour-counter></p>
        <section>
            <h3>Encuentra un producto</h3>
            <p>Busca por nombre o SKU en el catálogo. Abre la ficha para revisar las existencias y el historial.</p>
            <a class="button button-outline" href="#productos">Ir al catálogo</a>
        </section>
        <section hidden>
            <h3>Decide qué reponer</h3>
            <p>En Notificaciones puedes distinguir artículos agotados, existencias bajas y riesgo de agotamiento en siete días.</p>
            <a class="button button-outline" href="{{ route('workspace.notifications') }}">Abrir notificaciones</a>
        </section>
        @if ($canManageCatalog)
            <section hidden>
                <h3>Prepara una compra</h3>
                <p>Elige un proveedor, marca hasta cinco faltantes y revisa el total. Registra la recepción solo cuando llegue la mercancía.</p>
                <a class="button button-outline" href="{{ route('purchases.plan') }}">Agrupar por proveedor</a>
            </section>
            <section hidden>
                <h3>Prioriza el conteo</h3>
                <p>Empieza con la clase A. Estos artículos concentran la mayor parte del dinero invertido en existencias.</p>
                <a class="button button-outline" href="{{ route('inventory.abc') }}">Ver clasificación ABC</a>
            </section>
        @endif
    </div>
    <div class="wm-doctor-actions">
        <button class="button button-outline" type="button" data-prev>Anterior</button>
        <button class="button button-dark" type="button" data-next>Siguiente</button>
    </div>
</dialog>
