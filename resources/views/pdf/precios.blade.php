<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 12px; color: #111827; margin: 0; }
        .header { text-align: center; margin-bottom: 18px; }
        .header img { max-height: 70px; max-width: 220px; margin-bottom: 6px; }
        .header h1 { margin: 4px 0 2px; font-size: 20px; color: #dc2626; }
        .header p { margin: 0; color: #6b7280; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #d1d5db; padding: 5px 8px; }
        th { background: #f3f4f6; font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em; }
        .cat td { background: #fef2f2; font-weight: bold; color: #b91c1c; font-size: 12px; }
        .right { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .footer { margin-top: 18px; text-align: center; color: #9ca3af; font-size: 9px; }
    </style>
</head>
<body>
    <div class="header">
        @if($logoPath)
            <img src="{{ $logoPath }}">
        @endif
        <h1>{{ $negocio->nombre_negocio ?? "Diego's Pizza" }}</h1>
        <p>Lista de precios — {{ now()->setTimezone('America/Bogota')->format('d/m/Y') }}</p>
    </div>

    <table>
        <thead>
            <tr>
                <th>Producto</th>
                <th class="center">Tamaño</th>
                <th class="right">Precio</th>
            </tr>
        </thead>
        <tbody>
            @foreach($productos as $categoria => $items)
                <tr class="cat"><td colspan="3">{{ $categoria }}</td></tr>
                @foreach($items as $p)
                    @if($p->variants->isNotEmpty())
                        @foreach($p->variants as $v)
                            <tr>
                                <td>{{ $p->nombre }}</td>
                                <td class="center">{{ $v->tamanio }}</td>
                                <td class="right">${{ number_format((float) $v->precio, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    @else
                        <tr>
                            <td>{{ $p->nombre }}</td>
                            <td class="center">—</td>
                            <td class="right">${{ number_format((float) $p->precio, 0, ',', '.') }}</td>
                        </tr>
                    @endif
                @endforeach
            @endforeach
        </tbody>
    </table>

    <div class="footer">Generado el {{ now()->setTimezone('America/Bogota')->format('d/m/Y H:i') }}</div>
</body>
</html>
