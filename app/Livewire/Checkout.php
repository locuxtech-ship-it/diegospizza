<?php

namespace App\Livewire;

use App\Models\Cliente;
use App\Models\NegocioSetting;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoProducto;
use App\Models\Producto;
use App\Models\Punto;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

class Checkout extends Component
{
    public $items = [];
    public $subtotal = 0;
    public $total = 0;
    public $descuentoPuntos = 0;
    public $recompensaAplicada = null;
    public $recompensasDisponibles = [];
    public $recompensaSeleccionadaIndex = null;

    public $nombre = '';
    public $telefono = '';
    public $conjunto = '';
    public $torre = '';
    public $apto = '';
    public $notas = '';
    public $metodoPago = 'efectivo';

    public $pedidoCreado = false;
    public $pedidoId = null;
    public $whatsappUrl = '';
    public $whatsappComprobanteUrl = '';
    public $seguimientoUrl = '';
    public $seguimientoToken = '';

    public $clienteInfo = null;

    protected function rules(): array
    {
        $activos = array_keys(NegocioSetting::getActivePaymentMethods());
        return [
            'nombre' => 'required|min:3',
            'telefono' => 'required|min:10',
            'conjunto' => 'required|min:3',
            'metodoPago' => 'required|in:' . implode(',', $activos),
        ];
    }

    protected $messages = [
        'nombre.required' => 'El nombre es obligatorio',
        'nombre.min' => 'El nombre debe tener al menos 3 caracteres',
        'telefono.required' => 'El teléfono es obligatorio',
        'telefono.min' => 'El teléfono debe tener al menos 10 dígitos',
        'conjunto.required' => 'El conjunto es obligatorio',
        'conjunto.min' => 'El conjunto debe tener al menos 3 caracteres',
        'metodoPago.required' => 'Selecciona un método de pago',
    ];

    public function mount()
    {
        $this->items = session()->get('carrito', []);
        if (empty($this->items)) {
            return redirect()->route('menu');
        }
        $this->calcularTotales();
    }

    public function calcularTotales()
    {
        $this->subtotal = array_sum(array_map(fn($item) => $item['precio'] * $item['cantidad'], $this->items));
        $this->total = $this->subtotal;
    }

    public function updatedTelefono()
    {
        $this->descuentoPuntos = 0;
        $this->recompensaAplicada = null;
        $this->recompensasDisponibles = [];
        $this->recompensaSeleccionadaIndex = null;
        $this->total = $this->subtotal;

        $cliente = Cliente::where('telefono', $this->telefono)->first();
        if ($cliente) {
            $totalPedidos = $cliente->pedidos()->count();
            $settings = NegocioSetting::getSettings();
            $recompensas = collect($settings->puntos_recompensas ?? [])
                ->filter(fn($r) => $cliente->puntos_acumulados >= $r['puntos'])
                ->sortByDesc('puntos')
                ->values()
                ->toArray();
            $this->recompensasDisponibles = $recompensas;
            $this->clienteInfo = [
                'nombre' => $cliente->nombre,
                'total_pedidos' => $totalPedidos,
                'puntos' => $cliente->puntos_acumulados,
                'clasificacion' => $cliente->clasificacion,
                'clasificacion_label' => $cliente->clasificacion_label,
                'recompensas' => $recompensas,
            ];
            if (empty($this->nombre)) {
                $this->nombre = $cliente->nombre;
            }
            if (empty($this->conjunto) && $cliente->conjunto) {
                $this->conjunto = $cliente->conjunto;
            }
            if (empty($this->torre) && $cliente->torre) {
                $this->torre = $cliente->torre;
            }
            if (empty($this->apto) && $cliente->apto) {
                $this->apto = $cliente->apto;
            }
        } else {
            $this->clienteInfo = null;
        }
    }

    public function seleccionarRecompensa(?int $index)
    {
        $this->recompensaSeleccionadaIndex = $index;

        if ($index === null || !isset($this->recompensasDisponibles[$index])) {
            $this->descuentoPuntos = 0;
            $this->recompensaAplicada = null;
            $this->total = $this->subtotal;
            return;
        }

        $recompensa = $this->recompensasDisponibles[$index];
        $this->recompensaAplicada = $recompensa;

        if ($recompensa['tipo'] === 'porcentaje') {
            $this->descuentoPuntos = min($this->subtotal * $recompensa['valor'] / 100, $this->subtotal);
        } else {
            $this->descuentoPuntos = min($recompensa['valor'], $this->subtotal);
        }
        $this->total = $this->subtotal - $this->descuentoPuntos;
    }

    public function procesarPedido()
    {
        $this->validate();

        if (empty($this->items)) {
            session()->flash('error', 'El carrito está vacío');
            return;
        }

        // Validar stock: si un producto con control de stock ya no alcanza,
        // se frena el pedido (evita vender la última unidad dos veces).
        foreach ($this->items as $item) {
            $producto = Producto::find($item['id']);
            if ($producto && $producto->stock !== null && $producto->stock < (int) $item['cantidad']) {
                session()->flash('error', "Lo sentimos, «{$producto->nombre}» está agotado. Ajusta tu pedido.");
                return;
            }
        }

        $cliente = Cliente::firstOrCreate(
            ['telefono' => $this->telefono],
            [
                'nombre' => $this->nombre,
                'direccion' => '',
                'conjunto' => $this->conjunto,
                'torre' => $this->torre,
                'apto' => $this->apto,
            ]
        );

        $cliente->update([
            'nombre' => $this->nombre,
            'direccion' => '',
            'conjunto' => $this->conjunto,
            'torre' => $this->torre,
            'apto' => $this->apto,
            'notas' => $this->notas ?: $cliente->notas,
        ]);

        $pedido = DB::transaction(function () use ($cliente) {
            $pedido = Pedido::create([
                'cliente_id' => $cliente->id,
                'subtotal' => $this->subtotal,
                'descuento_puntos' => $this->descuentoPuntos,
                'total' => $this->total,
                'origen' => 'web',
                'estado' => 'pendiente_pago',
                'metodo_pago' => $this->metodoPago,
                'notas' => $this->notas,
            ]);

            foreach ($this->items as $item) {
                PedidoProducto::create([
                    'pedido_id' => $pedido->id,
                    'producto_id' => $item['id'],
                    'variant_id' => $item['variant_id'] ?? null,
                    'variant_tamanio' => $item['variant_tamanio'] ?? null,
                    'mitades' => $item['mitades'] ?? null,
                    'cantidad' => $item['cantidad'],
                    'precio_unitario' => $item['precio'],
                    'subtotal' => $item['precio'] * $item['cantidad'],
                ]);
            }

            Pago::create([
                'pedido_id' => $pedido->id,
                'monto' => $this->total,
                'metodo' => $this->metodoPago,
                'confirmado' => false,
                'fecha_pago' => now(),
            ]);

            return $pedido;
        });

        if (!($this->descuentoPuntos > 0 && $this->recompensaAplicada)) {
            $settings = NegocioSetting::getSettings();
            $montoPor = (float) ($settings->puntos_ganancia_monto ?? 100);
            $valorPor = (int) ($settings->puntos_ganancia_valor ?? 1);
            $puntosGanados = $montoPor > 0 ? (int) (($this->total / $montoPor) * $valorPor) : 0;
            Punto::create([
                'cliente_id' => $cliente->id,
                'puntos' => $puntosGanados,
                'concepto' => "Compra #{$pedido->numero_pedido}",
                'pedido_id' => $pedido->id,
            ]);
            $cliente->increment('puntos_acumulados', $puntosGanados);
        }

        if ($this->descuentoPuntos > 0 && $this->recompensaAplicada) {
            $puntosCanje = (int) $this->recompensaAplicada['puntos'];
            Punto::create([
                'cliente_id' => $cliente->id,
                'puntos' => -$puntosCanje,
                'concepto' => "Canje: {$this->recompensaAplicada['valor']}" . ($this->recompensaAplicada['tipo'] === 'porcentaje' ? '%' : '$') . " dto Pedido #{$pedido->numero_pedido}",
                'pedido_id' => $pedido->id,
            ]);
            $cliente->decrement('puntos_acumulados', $puntosCanje);
        }

        session()->forget('carrito');
        $this->pedidoCreado = true;
        $this->pedidoId = $pedido->numero_pedido;
        $this->seguimientoUrl = route('seguimiento.show', ['token' => $pedido->seguimiento_token]);
        $this->seguimientoToken = $pedido->seguimiento_token;

        $this->whatsappUrl = $this->generarWhatsAppUrl($pedido, $cliente);
        $telefonoTienda = '573106444759';
        if ($this->metodoPago === 'transferencia') {
            $mensaje = 'Hola, vengo de la app de Diego\'s Pizza 🍕 Este es mi pedido #' . $pedido->numero_pedido . '. Me gustaría recibir información sobre los medios de pago. ¡Gracias!';
        } else {
            $mensaje = 'Hola, vengo de la app de Diego\'s Pizza 🍕 Este es mi pedido #' . $pedido->numero_pedido . '. Me gustaría recibir información adicional sobre el estado de mi pedido. ¡Gracias!';
        }
        $this->whatsappComprobanteUrl = 'https://wa.me/' . $telefonoTienda . '?text=' . rawurlencode($mensaje);
    }

    private function generarWhatsAppUrl(Pedido $pedido, Cliente $cliente): string
    {
        $settings = NegocioSetting::getSettings();
        $telefonoTienda = '573106444759';
        $formato = fn($v) => '$ ' . number_format($v, 0, ',', '.');

        $lineas = [];
        $lineas[] = 'Vengo de https://diegospizzabq.click';
        $lineas[] = 'CO-' . $pedido->numero_pedido;
        $lineas[] = '🗓️ ' . $pedido->created_at->setTimezone('America/Bogota')->format('d/m/Y') . ' ⏰ ' . $pedido->created_at->setTimezone('America/Bogota')->format('h:i a');
        $lineas[] = '';
        $lineas[] = 'Tipo de servicio: Domicilio';
        $lineas[] = '';
        $lineas[] = 'Nombre: ' . $cliente->nombre;
        $lineas[] = 'Teléfono: 57 ' . $cliente->telefono;
        $lineas[] = 'Dirección: ' . $cliente->direccion_completa;
        $lineas[] = '';
        $lineas[] = '📝 Productos';
        foreach ($this->items as $item) {
            $mitades = !empty($item['mitades']) ? ' [' . collect($item['mitades'])->pluck('nombre')->implode(' / ') . ']' : '';
            $variant = !empty($item['variant_tamanio']) && empty($item['mitades']) ? ' (' . $item['variant_tamanio'] . ')' : '';
            $lineas[] = 'X' . $item['cantidad'] . ' ' . $item['nombre'] . $variant . $mitades . '  ' . $formato($item['precio'] * $item['cantidad']);
        }
        $lineas[] = '';
        $lineas[] = 'Subtotal: ' . $formato($pedido->subtotal);
        $lineas[] = 'Entrega: Por definir';
        $lineas[] = 'Total: ' . $formato($pedido->total);
        $lineas[] = '';
        $lineas[] = '💲 Pago';
        $lineas[] = 'Estado del pago: No pagado';
        $lineas[] = 'Total a pagar: ' . $formato($pedido->total);
        $lineas[] = 'Transferencia ' . $formato($pedido->total);
        $lineas[] = 'Llave ' . ($settings->llave ?? '3017226095');
        $lineas[] = 'Daviplata ' . ($settings->daviplata ?? '3007890081');
        $lineas[] = 'Nequi ' . ($settings->nequi ?? '3007890081');
        $lineas[] = '';
        $lineas[] = '👆 Envíanos este mensaje ahora. En cuanto lo recibamos estaremos atendiéndole.';

        return 'https://wa.me/' . $telefonoTienda . '?text=' . rawurlencode(implode("\n", $lineas));
    }

    #[Layout('layouts.store')]
    #[Title('Finalizar Pedido - Pizza Delivery')]
    public function render()
    {
        return view('livewire.checkout');
    }
}
