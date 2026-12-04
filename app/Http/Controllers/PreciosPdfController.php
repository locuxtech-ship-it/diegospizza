<?php

namespace App\Http\Controllers;

use App\Models\NegocioSetting;
use App\Models\Producto;
use Barryvdh\DomPDF\Facade\Pdf;

class PreciosPdfController extends Controller
{
    /**
     * Descarga un PDF sencillo con la lista de precios (con logo del negocio).
     */
    public function exportar()
    {
        if (!auth()->check() || !in_array(auth()->user()->role, ['admin', 'cajero'])) {
            abort(403);
        }

        $negocio = NegocioSetting::getSettings();

        $productos = Producto::with(['categoria', 'variants'])
            ->orderBy('categoria_id')
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get()
            ->groupBy(fn ($p) => $p->categoria?->nombre ?? 'Sin categoría');

        // Ruta física del logo (para que dompdf lo incruste; no usa URLs remotas).
        $logoPath = null;
        if (!empty($negocio->logo)) {
            $rel = ltrim(str_replace('storage/', '', $negocio->logo), '/');
            $candidate = storage_path('app/public/' . $rel);
            if (file_exists($candidate)) {
                $logoPath = $candidate;
            }
        }

        $pdf = Pdf::loadView('pdf.precios', [
            'negocio' => $negocio,
            'productos' => $productos,
            'logoPath' => $logoPath,
        ]);

        $pdf->setPaper('a4', 'portrait');

        $nombreArchivo = 'precios-' . ($negocio->nombre_negocio ?: 'productos') . '-' . now()->format('Y-m-d') . '.pdf';

        return $pdf->download($nombreArchivo);
    }
}
