<?php

namespace App\Services;

use App\Models\Pedido;
use App\Models\PedidoProducto;
use App\Models\Producto;

/**
 * Stock simple por producto: un campo `productos.stock`.
 *
 *  - NULL  = sin control (pizzas, mitades, etc.)
 *  - N     = unidades disponibles
 *
 * Se descuenta cuando un producto entra a un pedido y se repone cuando el
 * pedido se cancela o se borra. Nunca baja de 0.
 */
class StockService
{
    /** Descuenta `cantidad` unidades (si el producto tiene control de stock). */
    public static function descontar(Producto $producto, int $cantidad): void
    {
        if ($cantidad <= 0 || $producto->stock === null) {
            return;
        }

        Producto::where('id', $producto->id)
            ->whereNotNull('stock')
            ->decrement('stock', $cantidad);

        // Nunca deja stock negativo (por redondeos o concurrencia)
        Producto::where('id', $producto->id)
            ->whereNotNull('stock')
            ->where('stock', '<', 0)
            ->update(['stock' => 0]);
    }

    /** Repone `cantidad` unidades (si el producto tiene control de stock). */
    public static function reponer(Producto $producto, int $cantidad): void
    {
        if ($cantidad <= 0 || $producto->stock === null) {
            return;
        }

        Producto::where('id', $producto->id)
            ->whereNotNull('stock')
            ->increment('stock', $cantidad);
    }

    /**
     * Repone el stock de TODOS los productos de un pedido (al cancelarlo).
     * Se llama desde el hook de transición a "cancelado" del modelo Pedido.
     */
    public static function reponerPedido(Pedido $pedido): void
    {
        $items = PedidoProducto::where('pedido_id', $pedido->id)->get();

        foreach ($items as $item) {
            $producto = $item->producto;
            if ($producto) {
                static::reponer($producto, (int) $item->cantidad);
            }
        }
    }
}
