@extends('layouts.app')
@section('title', 'Segunda aprobación | Inventario WM')
@section('content')
<section class="panel wm-hub">
    <h1>Segunda aprobación</h1>
    <p>Verifica el destino y el saldo. Autorizar habilita todas las entregas del saldo de esta reserva.</p>
    <a href="{{ route('reservations.index') }}">Mis solicitudes</a>
    @forelse ($rows as $row)
        <form method="post" action="{{ route('reservations.endorse', $row->id) }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $row->revision }}">
            <h2>#{{ $row->id }} · {{ $row->name }} · {{ $row->sku }}</h2>
            <p>{{ $row->requested_by }} → {{ $row->destination }} · {{ $row->needed_on }}</p>
            <label><input type="checkbox" required name="confirm" value="1"> Autorizo {{ $row->quantity - $row->delivered }} de {{ $row->quantity }} unidades</label>
            <button class="button button-dark">Aprobar saldo</button>
        </form>
    @empty
        <p>Sin entregas pendientes de tu aprobación.</p>
    @endforelse
    {{ $rows->links() }}
</section>
@endsection
