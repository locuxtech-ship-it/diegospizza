<?php

namespace App\Models;

use App\Services\StockService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;

class PedidoProducto extends Model
{
    protected $table = 'pedido_productos';

    protected $fillable = [
        'pedido_id',
        'producto_id',
        'variant_id',
        'variant_tamanio',
        'cantidad',
        'precio_unitario',
        'subtotal',
        'notas',
        'mitades',
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'precio_unitario' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'mitades' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Al entrar un producto a un pedido se descuenta su stock (los
        // productos sin control de stock — stock NULL — no se tocan).
        static::created(function (self $pp) {
            try {
                $producto = $pp->producto;
                if ($producto) {
                    StockService::descontar($producto, (int) $pp->cantidad);
                }
            } catch (\Throwable $e) {
                // El stock NUNCA debe bloquear la creación del pedido (ni la
                // impresión de la comanda). Se registra y el pedido sigue.
                Log::error('Stock: no se pudo descontar (el pedido sigue en pie)', [
                    'producto_id' => $pp->producto_id,
                    'error' => $e->getMessage(),
                ]);
            }
        });

        // Al salir un producto de un pedido (borrado o edición) se repone.
        // Si el pedido ya está cancelado, la cancelación ya repuso el stock
        // (hook de Pedido), así que aquí se salta para no duplicar.
        static::deleted(function (self $pp) {
            try {
                $pedido = $pp->pedido;
                if ($pedido && $pedido->estado === 'cancelado') {
                    return;
                }

                $producto = $pp->producto;
                if ($producto) {
                    StockService::reponer($producto, (int) $pp->cantidad);
                }
            } catch (\Throwable $e) {
                Log::error('Stock: no se pudo reponer', [
                    'producto_id' => $pp->producto_id,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
