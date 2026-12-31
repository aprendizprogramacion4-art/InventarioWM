<?php

namespace App\Http\Controllers;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\LotBalances;
use App\Services\StockReservations;
use App\Services\StockWrite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class ReservationController extends Controller
{
    private function actor(): string
    {
        return session('inventory_username') ?: config('inventory.admin_username', 'admin');
    }

    private function event(int $id, string $action, int $units, ?string $notes = null): void
    {
        DB::table('reservation_events')->insert([
            'reservation_id' => $id, 'actor' => $this->actor(), 'action' => $action,
            'units' => $units, 'notes' => $notes, 'created_at' => now(),
        ]);
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'state' => ['sometimes', 'string', 'in:open,pending,reserved,completed,released,late,all'],
            'q' => ['nullable', 'string', 'max:80'],
            'product' => ['nullable', 'integer', 'exists:products,id'],
        ]);
        $state = $filters['state'] ?? 'open';
        $term = $filters['q'] ?? '';
        $admin = session('inventory_role') === 'admin' || session('admin_authenticated');
        $query = DB::table('stock_reservations as r')->join('products as p', 'p.id', '=', 'r.product_id')
            ->select('r.*', 'p.name', 'p.sku', 'p.stock', 'p.minimum_stock')
            ->selectSub(StockReservations::active()->whereColumn('product_id', 'r.product_id')
                ->selectRaw('COALESCE(SUM(quantity - delivered), 0)'), 'held');
        if (! $admin) {
            $query->where('r.employee_id', $request->attributes->get('inventory_account')->id);
        }
        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                foreach (['p.name', 'p.sku', 'r.destination', 'r.requested_by'] as $column) {
                    $q->orWhereRaw("instr(lower({$column}), lower(?)) > 0", [$term]);
                }
            });
        }
        if (in_array($state, ['open', 'late'], true)) {
            $query->whereIn('r.state', ['pending', 'reserved']);
            if ($state === 'late') {
                $query->where('r.needed_on', '<', today()->toDateString());
            }
        } elseif ($state !== 'all') {
            $query->where('r.state', $state);
        }
        $page = $query->orderBy('r.needed_on', in_array($state, ['completed', 'released', 'all']) ? 'desc' : 'asc')
            ->orderByDesc('r.id')->simplePaginate(12)->appends(['state' => $state, 'q' => $term]);
        $events = DB::table('reservation_events')->whereIn('reservation_id', $page->pluck('id'))
            ->orderByDesc('id')->get()->groupBy('reservation_id');
        $selected = Product::find($filters['product'] ?? null);

        return view('reservations.index', compact('admin', 'page', 'events', 'selected', 'term', 'state') + [
            'totals' => $admin ? StockReservations::totals() : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'destination' => ['required', 'string', 'min:3', 'max:100'],
            'quantity' => ['required', 'integer', 'between:1,1000000'],
            'needed_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], [
            'product_id.*' => 'Selecciona un producto del catálogo.',
            'destination.*' => 'Indica el área o la persona que recibirá las unidades.',
            'quantity.*' => 'Solicita entre 1 y 1.000.000 de unidades enteras.',
            'needed_on.*' => 'Selecciona hoy o una fecha posterior.',
        ]);
        StockWrite::run(function () use ($request, $data) {
            if (DB::table('stock_reservations')->where('token', $data['token'])->exists()) {
                throw ValidationException::withMessages(['token' => 'Esta solicitud ya fue registrada.']);
            }
            $id = DB::table('stock_reservations')->insertGetId($data + [
                'employee_id' => $request->attributes->get('inventory_account')?->id,
                'requested_by' => $this->actor(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->event($id, 'Solicitud', $data['quantity']);
        });

        return redirect()->route('reservations.index')->with('status', 'Solicitud registrada. La aprobación separará las unidades.');
    }

    public function decide(Request $request, int $reservation): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'decision' => ['required', 'in:reserve,release,deliver'],
            'units' => ['required_if:decision,deliver', 'nullable', 'integer', 'between:1,1000000'],
            'mode' => ['required_if:decision,deliver', 'nullable', 'in:fefo,plain'],
            'note' => ['required_if:decision,release', 'nullable', 'string', 'min:3', 'max:200'],
        ], [
            'units.*' => 'Escribe una cantidad entera positiva para entregar.',
            'note.*' => 'Explica el cierre con un motivo de 3 a 200 caracteres.',
        ]);
        $message = StockWrite::run(function () use ($reservation, $data) {
            $row = DB::table('stock_reservations')->find($reservation);
            abort_unless($row, 404);
            $action = $data['decision'];
            if ($row->revision !== (int) $data['revision'] || ! in_array($row->state, ['pending', 'reserved'])
                || ($action === 'reserve' && $row->state !== 'pending') || ($action === 'deliver' && $row->state !== 'reserved')) {
                throw ValidationException::withMessages(['revision' => 'La solicitud cambió. Actualiza la lista antes de continuar.']);
            }
            $product = Product::findOrFail($row->product_id);
            $remaining = $row->quantity - $row->delivered;
            $amount = $action === 'deliver' ? (int) $data['units'] : $remaining;
            if ($amount > $remaining) {
                throw ValidationException::withMessages(['units' => 'La entrega supera el saldo pendiente.']);
            }
            if ($action === 'reserve' && $amount > $product->stock - StockReservations::held($product->id)) {
                throw ValidationException::withMessages(['units' => 'No hay suficientes unidades libres. Revisa las demás reservas o registra la entrada pendiente.']);
            }
            $state = match ($action) {
                'release' => 'released',
                'reserve' => 'reserved',
                'deliver' => $remaining === $amount ? 'completed' : 'reserved',
            };
            $updated = DB::table('stock_reservations')->where('id', $reservation)->where('revision', $row->revision)
                ->update(['state' => $state, 'revision' => $row->revision + 1, 'updated_at' => now(),
                    'delivered' => $row->delivered + ($action === 'deliver' ? $amount : 0)]);
            if (! $updated) {
                throw ValidationException::withMessages(['revision' => 'La solicitud cambió. Recarga la página.']);
            }
            if ($action === 'deliver') {
                $this->dispatchUnits($product, $reservation, $amount, $data['mode']);
            }
            $label = match ($action) {
                'reserve' => 'Reserva confirmada',
                'release' => $row->state === 'pending' ? 'Solicitud rechazada' : 'Saldo liberado',
                'deliver' => $state === 'completed' ? 'Entrega completa' : 'Entrega parcial',
            };
            $this->event($reservation, $label, $amount, $data['note'] ?? null);

            return $label.' · '.$amount.' unidades.';
        });

        return back()->with('status', $message);
    }

    private function dispatchUnits(Product $product, int $id, int $units, string $mode): void
    {
        if ($mode === 'plain') {
            $tagged = LotBalances::query()->where('product_id', $product->id)->get()->sum(fn ($lot) => max(0, $lot->balance));
            if ($units > $product->stock - $tagged) {
                throw ValidationException::withMessages(['units' => 'Faltan unidades sin lote. Revisa los lotes y selecciona FEFO si corresponde.']);
            }
        }
        $parts = $mode === 'fefo' ? LotBalances::allocate($product->id, $units, $product->stock) : [['quantity' => $units]];
        if (! $parts) {
            throw ValidationException::withMessages(['units' => 'No hay suficientes unidades con fecha vigente. Se conserva la reserva.']);
        }
        $before = $product->stock;
        foreach ($parts as $part) {
            $after = $before - $part['quantity'];
            if (DB::table('products')->where('id', $product->id)->where('stock', $before)
                ->update(['stock' => $after, 'updated_at' => now()]) !== 1) {
                throw ValidationException::withMessages(['units' => 'Las existencias cambiaron. Actualiza la solicitud.']);
            }
            $movement = new InventoryMovement($part + [
                'product_id' => $product->id, 'type' => 'exit', 'reason' => 'consumption',
                'created_by' => $this->actor(), 'notes' => 'Entrega interna · Reserva #'.$id,
                'stock_before' => $before, 'stock_after' => $after,
            ]);
            if (! $movement->save()) {
                throw new RuntimeException('No se pudo registrar la entrega.');
            }
            $before = $after;
        }
    }
}
