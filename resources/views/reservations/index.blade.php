@extends('layouts.app')
@section('title', 'Reservas internas | Inventario WM')
@section('content')
@php
    $states = \App\Services\StockReservations::STATES;
@endphp
<section class="page-heading">
    <div><h1>Reservas internas</h1><p>Separa unidades para un área y registra cada entrega.</p></div>
    <x-wm.button :href="route('dashboard')" variant="outline">Inventario</x-wm.button>
</section>
<div class="wm-reservations">
    @if ($admin)
        <p>Desde {{ config('inventory.critical_units') }} unidades por reserva, el despacho exige segunda aprobación.
            @unless (config('inventory.reviewer_id'))
                Configura INVENTORY_REVIEWER_ID antes de entregar cantidades críticas.
            @endunless
        </p>
    @elseif (request()->attributes->get('inventory_account')?->id === config('inventory.reviewer_id'))
        <a class="button button-dark" href="{{ route('reservations.review') }}">Revisar entregas críticas</a>
    @endif
    @if ($admin)
        <nav class="wm-reserve-cards" aria-label="Resumen de solicitudes">
            @foreach (['pending' => ['Por aprobar', $totals->waiting], 'reserved' => ['Reservas activas', $totals->active], 'open' => ['Unidades separadas', $totals->held], 'late' => ['Atrasadas', $totals->late]] as $key => [$caption, $value])
                <a class="panel wm-reserve-link" href="{{ route('reservations.index', ['state' => $key]) }}" @if ($state === $key) aria-current="page" @endif>
                    <span>{{ $caption }}</span><strong @class(['wm-late' => $key === 'late' && $value])>{{ $value }}</strong>
                </a>
            @endforeach
        </nav>
    @endif
    <details class="panel wm-request" id="solicitar" @if ($selected || $errors->hasAny(['product_id','destination','quantity','needed_on'])) open @endif>
        <summary>Nueva solicitud</summary>
        <p>Solicitar no cambia el stock. Al aprobar, las unidades quedan separadas hasta su entrega o liberación.</p>
        <form method="POST" action="{{ route('reservations.store') }}" class="wm-request-grid">
            @csrf
            <input type="hidden" name="token" value="{{ \Illuminate\Support\Str::uuid() }}">
            <label class="wm-request-product">Producto o SKU
                <input type="text" class="wm-control" data-product-autocomplete data-target="#reserve-id" data-list="#reserve-list"
                    data-endpoint="{{ route('products.lookup') }}" data-hint="#reserve-hint" data-require-selection="true" required
                    list="reserve-list" autocomplete="off" placeholder="Busca por nombre o código" value="{{ $selected ? $selected->name.' · '.$selected->sku : '' }}">
                <input type="hidden" id="reserve-id" name="product_id" value="{{ $selected?->id }}">
                <datalist id="reserve-list"></datalist>
                <small id="reserve-hint">Selecciona un resultado de la lista.</small>
            </label>
            <label>Área o destinatario<input class="wm-control" name="destination" value="{{ old('destination') }}" required minlength="3" maxlength="100" placeholder="Ej. Mantenimiento"></label>
            <label>Unidades<input class="wm-control" type="number" name="quantity" value="{{ old('quantity', 1) }}" min="1" max="1000000" required></label>
            <label>Fecha necesaria<input class="wm-control" type="date" name="needed_on" min="{{ today()->toDateString() }}" value="{{ old('needed_on', today()->toDateString()) }}" required></label>
            <button type="submit" class="button button-dark">Enviar solicitud</button>
        </form>
    </details>
    <section class="panel wm-analysis">
        <h2>{{ $admin ? 'Bandeja de solicitudes' : 'Mis solicitudes' }}</h2>
        <form class="wm-operation-filters" method="GET" action="{{ route('reservations.index') }}">
            <label>Buscar<input class="wm-control" type="search" name="q" maxlength="80" value="{{ $term }}" placeholder="Producto, área o usuario"></label>
            <label>Estado<select class="wm-control" name="state">
                @foreach (['open' => 'En curso', 'late' => 'Atrasadas'] + $states + ['all' => 'Todas'] as $key => $caption)
                    <option value="{{ $key }}" @selected($state === $key)>{{ $caption }}</option>
                @endforeach
            </select></label>
            <button type="submit" class="button button-outline">Filtrar</button>
            <x-wm.button :href="route('reservations.index')" variant="outline">Limpiar</x-wm.button>
        </form>
        @forelse ($page as $row)
            @php
                $open = in_array($row->state, ['pending', 'reserved']);
                $pending = $row->state === 'pending';
                $balance = $row->quantity - $row->delivered;
                $free = $row->stock - $row->held;
            @endphp
            <article class="wm-reservation">
                <div>
                    <small>#{{ $row->id }} · {{ $row->sku }} · {{ $states[$row->state] }}</small>
                    <h3>{{ $row->name }}</h3>
                    <p>{{ $row->destination }} · {{ $row->requested_by }}</p>
                    <strong @class(['wm-late' => $open && $row->needed_on < today()->toDateString()])>
                        {{ $open && $row->needed_on < today()->toDateString() ? 'Atrasada' : 'Fecha necesaria' }} · {{ $row->needed_on }}
                    </strong>
                </div>
                <div>
                    <strong>{{ $row->delivered }} de {{ $row->quantity }} entregadas</strong>
                    <progress aria-label="Unidades entregadas" value="{{ $row->delivered }}" max="{{ $row->quantity }}"></progress>
                    <small>{{ $row->stock }} físicas · {{ $row->held }} reservadas · {{ $free }} libres</small>
                    @if ($admin && $free < $row->minimum_stock && $open)
                        <p><x-wm.button :href="route('purchases.create', ['restock' => $row->product_id])" size="sm" variant="outline">Revisar reposición</x-wm.button></p>
                    @endif
                    @if ($pending && $free < $balance)<p class="wm-late">Faltan {{ $balance - $free }} unidades libres para aprobar.</p>@endif
                </div>
                <div>
                    @if ($open && $admin)
                        <form method="POST" action="{{ route('reservations.decide', $row->id) }}" data-confirm="{{ $pending ? '¿Separar estas unidades?' : '¿Confirmar la entrega y descontar existencias?' }}" data-action="{{ $pending ? 'Reservar' : 'Entregar' }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $row->revision }}">
                            <input type="hidden" name="decision" value="{{ $pending ? 'reserve' : 'deliver' }}">
                            @unless ($pending)
                                <label>Unidades a entregar<input class="wm-control" type="number" name="units" min="1" max="{{ $balance }}" value="{{ $balance }}" required></label>
                                <label>Asignación<select class="wm-control" name="mode" required>
                                    <option value="">Elige cómo entregar</option>
                                    <option value="fefo">FEFO · lotes vigentes</option>
                                    <option value="plain">Unidades sin lote</option>
                                </select></label>
                            @endunless
                            <button type="submit" class="button button-dark" @disabled($pending && $free < $balance)>{{ $pending ? 'Reservar '.$balance.' unidades' : 'Confirmar entrega' }}</button>
                        </form>
                        <details>
                            <summary>{{ $pending ? 'Rechazar solicitud' : 'Liberar saldo' }}</summary>
                            <form method="POST" action="{{ route('reservations.decide', $row->id) }}" data-confirm="¿Cerrar la solicitud sin descontar más unidades?" data-action="Cerrar solicitud">
                                @csrf
                                <input type="hidden" name="revision" value="{{ $row->revision }}">
                                <input type="hidden" name="decision" value="release">
                                <label>Motivo<input class="wm-control" name="note" required minlength="3" maxlength="200"></label>
                                <button class="button button-outline" type="submit">Confirmar cierre</button>
                            </form>
                        </details>
                    @endif
                    <details>
                        <summary>Historial</summary>
                        @foreach ($events->get($row->id, []) as $event)
                            <p>{{ $event->action }} · {{ $event->units }} unidades<br><small>{{ $event->actor }} · {{ $event->created_at }}</small> {{ $event->notes }}</p>
                            @if ($admin && in_array($event->action, ['Entrega parcial', 'Entrega completa']))
                                <a class="button button-outline" href="{{ route('warehouse.receipt', $event->id) }}">Firmar y descargar PDF #{{ $event->id }}</a>
                            @endif
                        @endforeach
                    </details>
                </div>
            </article>
        @empty
            <p>No hay solicitudes para estos filtros.</p>
        @endforelse
        {{ $page->links() }}
    </section>
</div>
@endsection
