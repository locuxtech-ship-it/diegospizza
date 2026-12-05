# Changelog — Diego's Pizza

## [04-12-2026] — Checklist de cierre obligatorio y persistido (v4.14)

### Necesidad
Que la ejecución del checklist sea **obligatoria** para cerrar la caja y quede **constancia** (que no dependa solo de la memoria del cajero).

### Cambios
- **Migración** `2026_12_04_000001_add_checklist_to_cierres_caja_table`: columna `cierres_caja.checklist` (JSON) para guardar las 6 actividades como constancia.
- **Modelo `CierreCaja`**: `checklist` en fillable + cast `array`.
- **`CierreCajaPage`**: carga el checklist guardado al abrir la página y lo **persiste** al guardar. El cierre (`cuadrado`) sigue **bloqueado** hasta marcar las 6 actividades (comportamiento ya presente en v4.13, ahora con registro en BD).

### Resultado
- El cajero no puede cuadrar la caja sin marcar las 6 actividades.
- El checklist queda guardado en el registro del cierre (prueba de que se hizo), visible al reabrir la página.

### Puntos de Restauración
- Tag: `pre-checklist-persist` (commit `607060e`)
- Deploy: commit `fffa434`

### Verificado en producción
- Columna `checklist` presente ✓
- Round-trip JSON: guarda y lee las 6 como array, completas ✓
- 0 errores en logs ✓

## [04-12-2026] — Checklist de cierre antes de cuadrar la caja (v4.13)

### Necesidad
Al final de la jornada, antes de cerrar la caja, que al cajero le aparezca un checklist con las actividades de cierre del negocio (recordatorio).

### Cambios
- Nueva sección **"✅ Checklist de cierre"** en la página Cierre de Caja, con 6 actividades:
  1. Quesos cortados y congelados
  2. Neveras cerradas
  3. Báscula y máquina de masa limpios
  4. Foto de inventario
  5. Foto de gas y agua cerrada
  6. Ventanas cerradas
- **Bloquea el cierre** (cuadrar la caja, `efectivoReal != null`): si no están las 6 marcadas, muestra un aviso "Checklist incompleto" y no guarda.
- Contador de progreso **X/6** con color (gris → ámbar → verde) e ítems tachados al marcarlos.

### Puntos de Restauración
- Tag: `pre-checklist-cierre` (commit `44e3f6e`)
- Deploy: commit `acc87db`

### Verificado en producción
- Lógica `checklistCompleto()`: vacío/parcial → bloquea, completo → permite ✓
- Panel y ruta de cierre cargan (login 200, cierre-caja 302 sin sesión) ✓
- 0 errores en logs ✓

## [04-12-2026] — Botón "Descargar precios" en PDF (v4.12)

### Necesidad
Descargar un PDF sencillo con todos los precios desde la página de Productos, con el logo del negocio.

### Cambios
- Nueva dependencia **`barryvdh/laravel-dompdf ^3.1`** (HTML → PDF).
- **`PreciosPdfController`**: genera un PDF A4 (vertical) con los productos **agrupados por categoría**, tabla simple (Producto | Tamaño | Precio), y el **logo del negocio** incrustado (ruta física, sin URLs remotas).
- Vista **`pdf/precios.blade.php`**: cabecera con logo + nombre del negocio + fecha, tabla con colores por categoría, pie con fecha/hora.
- Ruta **`GET /admin/precios/pdf`** (protegida: solo admin y cajero).
- Botón **"Descargar precios"** en el header de la página de Productos (`ListProductos::getHeaderActions()`).

### Puntos de Restauración
- Tag: `pre-pdf-precios` (commit `0f62217`)
- Deploy: commit `e44392a`

### Verificado en producción
- dompdf instalado en el contenedor ✓
- PDF válido (`%PDF`, 933 KB con logo incrustado, 9 categorías) ✓
- Ruta registrada y protegida (403 sin login) ✓
- 0 errores en logs ✓

## [04-12-2026] — Aumento de precios: pizzas +$2.000, adiciones +$1.000 (v4.11)

### Cambio (migración de datos, reversible)
- **Pizzas**: +$2.000 en las variantes `Personal 26 Cm` y `Mediano 36 Cm` (78 variantes).
- **Adiciones** (categoría 5): +$1.000 en todas sus variantes (34 variantes).
- **No se tocó** Bordes (categoría 10) ni otros productos.
- **Pizza Mitad y Mitad** sube automáticamente $2.000 (su precio = máx. del Mediano 36 Cm de sus 2 sabores, que ya subió).

### Puntos de Restauración
- Tag: `pre-aumento-precios` (commit `60bd9d4`)
- Deploy: commit `8dfdbef` · Migración `2026_12_04_000000_aumento_precios_pizzas_adiciones` (con `down()` para revertir)

### Verificado en producción
- Jamón: Personal $24.000→$26.000, Mediano $36.000→$38.000 ✓
- Adición Jamón: $7.500→$8.500, $9.000→$10.000 ✓
- Bordes sin cambios ($10.000/$17.000 y $12.000/$19.000) ✓
- Conteos intactos (39/39 pizzas, 19/19 personal/mediano) ✓
- 0 errores en logs ✓

## [29-11-2026] — Fix crítico: stock UNSIGNED revertía pedidos y no imprimía la comanda (v4.10.3)

### Bug reportado
"El pedido #3 de hoy se registró desde el PDV pero no salió la comanda". Al revisar: **el pedido nunca se guardó** (se revertía en cada intento).

### Causa raíz
La columna `productos.stock` es **`UNSIGNED`** y `StockService::descontar()` hacía `stock = stock - 1` sin verificar. Al vender un producto que ya estaba en **stock 0**, la resta `0 - 1` lanzaba:
`SQLSTATE[22003]: BIGINT UNSIGNED value is out of range in 'productos.stock - 1'`
→ la excepción **revertía la transacción del pedido entero** (no guardaba ni imprimía). El cajero reintentó ~6 veces (evidencia: 6 errores en log + hueco de autoincrement 3631–3636).

### Cambios
- `StockService::descontar()`: ahora descuenta **solo si hay stock suficiente** (`stock >= cantidad`) y, si queda poco, lo deja en **0** (agotado). Nunca resta por debajo de 0.
- **Protección extra**: los hooks de stock (`PedidoProducto::created/deleted`, `Pedido::updating` al cancelar) quedaron envueltos en `try/catch` + `Log::error`. Un fallo de stock **nunca más bloquea** la creación/impresión de un pedido (el pedido se guarda igual).

### Nota para el usuario
El pedido #3 original (18:05–18:11) **no se pudo recuperar** (se revirtió en la BD). Se volvió a registrar correctamente a las 18:18 (id 3637).

### Puntos de Restauración
- Tag: `pre-fix-stock-underflow` (commit `cf7c0a6`)
- Deploy: commit `bb0e843`

### Verificado en producción
- Vender producto en stock 0 → **no lanza error**, stock queda en 0 ✓
- Pedidos #3 y #4 se guardaron correctamente tras el fix ✓
- Sin errores nuevos en logs tras el deploy ✓

## [29-11-2026] — Cajero también edita el stock en línea (v4.10.2)

### Cambio
El usuario pidió que el **cajero** también pueda modificar el stock. Ahora el campo **Stock** de la lista de Productos es editable por **admin y cajero** (antes solo admin).

### Alcance exacto
- ✅ Cajero **edita el stock en línea** (igual que el admin).
- ❌ El **formulario completo** de producto (nombre, precio, ingredientes, crear/eliminar) sigue siendo **exclusivo de admin** — el cajero solo puede: ver la lista, ocultar/mostrar productos, y ajustar stock.

### Puntos de Restauración
- Tag: `pre-stock-cajero` (commit `c1557af`)
- Deploy: commit `c66ac68`

### Verificado en producción
- Panel carga (200), 0 errores en logs ✓

## [29-11-2026] — Stock editable en línea desde la lista de productos (v4.10.1)

### Mejora pedida por el usuario
Antes había que entrar producto por producto para poner el stock. Ahora se edita directo en la lista.

### Cambio
- La columna **"Stock"** en la lista de Productos ahora es un **campo editable en línea** (`TextInputColumn`): escribes el número y se guarda solo.
- **Vacío = sin control** de stock (se convierte a `NULL`); **0 = agotado**.
- El número se colorea según el nivel: gris (vacío), 🔴 0, 🟡 1–5, 🟢 6+.
- **Solo admin** puede editarlo; el cajero la ve deshabilitada.
- Validación `integer min:0`; tooltip aclaratorio en la cabecera.

### Puntos de Restauración
- Tag: `pre-stock-inline` (commit `51660a9`)
- Deploy: commit `ec0ff0d`

### Verificado en producción
- Menú y panel admin cargan (200) ✓
- Guardado en línea: `"5"` → `5`, vacío → `NULL` (cast correcto, rollback) ✓
- 0 errores en logs ✓

## [29-11-2026] — Inventario simple por producto (v4.10)

### Necesidad
Hay productos que sí se tienen en stock físico (lasañas, bebidas) y se quiere saber cuántas van quedando a medida que se incluyen en los pedidos; cuando se agotan, que el producto salga marcado como **AGOTADO** en el menú. Los productos "compuestos" (pizzas = harina+agua+…) quedan fuera de este primer paso (recetas = más adelante).

### Decisiones (confirmadas con el usuario)
- Agotado → **gris con badge "AGOTADO"** y botón deshabilitado.
- Stock **por producto completo** (no por tamaño/variante).
- **Solo el número actual** (sin historial de movimientos).
- Administración en **columna + editar en Productos** (sin pantalla nueva).

### Cómo funciona
- Campo **`productos.stock`** (entero, nullable): `NULL` = sin control (pizzas, mitades), número = unidades disponibles.
- **Descuento automático** cuando un producto entra a un pedido (web, PDV manual o edición) — vía evento `created` de `PedidoProducto`.
- **Reposición automática** cuando el producto sale de un pedido (evento `deleted`) o el pedido se **cancela** (hook de transición a `cancelado` en `Pedido`). El `deleted` salta la reposición si el pedido ya estaba cancelado (evita doble repo).
- **Nunca baja de 0** (clamp en `StockService`).
- Los 3 borrados de `pedido_productos` (Comandas + EditPedido) se convirtieron a `delete()` de Eloquent para que el evento `deleted` dispare (el query builder no dispara eventos).
- **Menú**: tarjeta gris + badge "AGOTADO" + botón deshabilitado.
- **Checkout**: valida stock antes de crear el pedido (evita vender la última unidad dos veces).
- **Admin**: campo "Stock disponible" (vacío = sin control) en el form + columna "Stock" con color (🟢/🟡/🔴, `—` sin control) en la lista.

### Archivos
- Migración `2026_11_29_000000_add_stock_to_productos_table`
- `Producto` (fillable/cast + accessor `agotado`), `PedidoProducto` (hooks created/deleted), `Pedido` (hook cancelación)
- Nuevo `App\Services\StockService` (descontar/reponer/reponerPedido)
- `Comandas`, `EditPedido` (borrados → Eloquent), `Cart` (bloquea agotado), `Checkout` (valida stock)
- `ProductoForm` (campo), `ProductosTable` (columna), `menu.blade` (gris + AGOTADO)

### Puntos de Restauración
- Tag: `pre-inventario` (commit `f96801f`)
- Deploy: commit `a929836`

### Verificado en producción
- Migración: columna `stock` presente, 68 productos, 0 con stock (todos sin control aún) ✓
- Ciclo transaccional (rollback): stock 10 → vender 3 → 7 → borrar → 10 ✓
- Menú: badge "AGOTADO" + botón "Agotado" aparecen al poner stock=0 (prueba revertida, 0 productos con stock al final) ✓
- Checkout y menú responden sin errores en logs ✓

## [20-11-2026] — Doble capacidad: cajero que también reparte (v4.9)

### Necesidad
Hay ocasiones en que el cajero sale a entregar pedidos (por la ventana o cerca de la cocina) y se quiere **llevar registro de cuántos entrega**. El sistema era "o cajero o repartidor" (una sola columna `role`).

### Decisión
**Opción B (elegida)**: usuario con doble capacidad en vez de un segundo usuario falso. El segundo usuario habría partido los reportes en dos identidades y obligaba a cerrar/abrir sesión para marcar entregas.

### Cambios
- **Migración** `2026_11_20_130000_add_puede_repartir_to_users_table`: columna `users.puede_repartir` (boolean, default false) + backfill → los 4 repartidores actuales quedaron en `true` (4/4 verificado).
- **`User::puedeRepartir()`**: rol repartidor **o** bandera activada; **admin siempre `false`** (aunque tenga la bandera). Scope `User::repartidores()` = mismos criterios + excluye admin.
- **Mis Entregas**: `canAccess()` ahora usa `puedeRepartir()` — el cajero con la capacidad puede abrir su vista (solo ve pedidos asignados a él: llegué / entregado / histórico).
- **Dropdowns de asignación** (Comandas ×2, PedidosTable, PedidoForm): ahora usan el scope `repartidores()` — el cajero con la capacidad **aparece en el dropdown**.
- **Usuarios (solo admin)**: toggle **"También sale a repartir"** en el form (solo visible cuando el rol es Cajero) + columna **"Reparte"** (🛵 Sí / No) en la tabla.
- **Sin cambios**: home/Dashboard (el doble rol entra a **Comandas**, no a Mis Entregas), permisos de cajero, reportes (agrupan por `repartidor_id` sin filtrar rol — ya funcionaba).

### Cómo se usa
1. Admin → Configuración → Usuarios → editar al cajero → activar **"También sale a repartir"** → Guardar.
2. En PDV (Comandas) asignar el pedido a ese cajero cuando salga a entregar.
3. El cajero abre **🛵 Mis Entregas** desde el menú y marca 📍 llegué / ✅ entregado.
4. En **Reportes** sus entregas aparecen bajo su nombre (con promedios de ruta/puerta).

### Puntos de Restauración
- Tag: `pre-doble-rol` (commit `f9c37cf`)
- Deploy: commit `67f31d6`

### Verificado en producción
- Migración: columna presente, backfill 4/4 repartidores con flag ✓
- Tinker: cajero sin flag → `false`; con flag → `true`; repartidor → `true`; admin con flag → `false` ✓
- Scope repartidores: solo los 4 repartidores reales (sin admins) ✓
- 0 errores en logs

## [20-11-2026] — Fix: las reseñas se ataban al pedido equivocado

### Bug reportado / detectado
**Todas las reseñas recientes quedaban pegadas a pedidos de junio.** Verificado en BD: las reviews 47–61 (23/08 → 25/10) estaban atadas a pedidos creados en junio (p. ej. la review del 25/10 quedó en el pedido id 22 creado el 10/06).

### Causa raíz
`review-form.blade.php` hacía `POST /review/{numero_pedido}` pero `ReviewController::store()` busca `Pedido::where('id', …)`. Como `numero_pedido` es un **contador diario** (1, 2, 3…) e `id` es autoincrement global, el número del día coincidía con pedidos viejos. El GET del formulario sí usaba `id` — solo el POST estaba mal. Además, como `store()` tomaba el cliente del pedido equivocado, las reseñas guardaban el **teléfono/cliente de junio** (por eso el cruce de clientes "difieren": era síntoma del mismo bug).

### Cambio
- `resources/views/public/review-form.blade.php`: la acción del form ahora usa **`$pedido->id`** (consistente con el GET y con todos los enlaces — WhatsApp, página de seguimiento y barra flotante ya usaban `id`).

### Puntos de Restauración
- Tag: `pre-fix-resena-post` (commit `41a8f23`)
- Deploy: commit `67a5272`

### Verificado en producci�n
- `GET /review/3402` (pedido finalizado sin reseña) → `action="…/review/3402"` (usa **id**), ya no `/review/10` (numero_pedido) ✅
- Sin errores nuevos en logs.

### Reataje histórico — EJECUTADO ✅
Análisis solo-lectura de las 33 reseñas desatadas:
- **20 reatajables con alta confianza**: candidato **único el mismo día** de la reseña (el contador diario garantiza unicidad por día), destino `finalizado`, sin reseña previa (0 conflictos). Ej.: review 61 → pedido 2838 (25/10), review 60 → 2702 (18/10)…
- **13 sin destino seguro**: 9 no tienen ningún pedido con ese número en toda la BD (probablemente pedidos borrados), 4 tienen 2–5 candidatos en la ventana (ambigüedad). **Se dejaron como estaban.**

**Ejecutado** (migración `2026_11_20_120000_reattach_reviews_to_correct_pedidos`, commit `823e1df`):
- Backup previo: `/backups/diegospizza/pre-reataje-resenas-20261120.sql` (3.2 MB, `Dump completed` ✓)
- Punto de restauración: tag `pre-reataje-resenas` (`018c3c2`)
- Guardas: idempotente (solo si sigue en el pedido equivocado), fecha (UTC) debe coincidir, nunca deja 2 reseñas en un pedido, **no toca `updated_at`**
- Corrige también `cliente_id`/`nombre`/`telefono` (quedaron con el cliente del pedido equivocado)
- **Verificado en producción**: 20/20 con `CLI OK` + `FECHA OK`, 0 en junio, 0 destinos duplicados, 13 intactas, total de reseñas sin cambios (61), 0 errores en logs

## [20-11-2026] — Seguimiento público de pedido con token (v4.8)

### Qué se incluyó
- **Página pública `/seguimiento/{token}`** (token aleatorio de 32 hex por pedido): timeline de 5 pasos con horas, badge "ACTUALIZANDO EN VIVO", auto-refresh cada 5 s, **sin datos personales** (ni nombre, teléfono ni dirección), botón "⭐ Deja tu reseña" cuando finaliza y "← Volver al menú".
- **API `/api/seguimiento/{token}`** (JSON) que alimenta la página y la barra flotante: estado, pasos con horas, `review_url` y `seguimiento_url`.
- **Checkout**: botón "📍 Seguir mi pedido en vivo" en el bloque de confirmación; además guarda el pedido en `localStorage` (`miPedidoSeguimiento`).
- **Layout público (menú/checkout)**: barra flotante "Mi pedido" (rojo/naranja) que muestra el estado al cargar, se reemplaza por "⭐ Deja tu reseña" cuando finaliza, **desaparece si el pedido se cancela** y se sobreescribe con cada pedido nuevo. El botón del carrito (cart-fab) sube para no solaparse (`body.con-barra`).
- **Ticket**: QR (SVG) + URL de seguimiento en el pie, generado con `chillerlan/php-qrcode` dentro de `try/catch` — si la librería falla, el ticket imprime igual sin QR.
- **composer**: `chillerlan/php-qrcode ^5.0` como dependencia **directa** (ya venía de forma transitiva vía Filament, 5.0.5 — no se descargó nada nuevo).

### Migración
- `2026_11_20_090000_add_seguimiento_token_to_pedidos_table`: columna `pedidos.seguimiento_token` (única, nullable) + **backfill** de los 3.384 pedidos existentes.

### Puntos de restauración
- Tag: `pre-seguimiento` (commit `63b810f`)
- Deploy: commit `1ed641e`

### Bugs encontrados y corregidos durante el deploy
- **Ticket 500**: un comentario `// ... <?xml ...?>` en `ticket.blade.php` salía del modo PHP (en comentarios `//`, `?>` cierra el bloque) → fix en `ccd7f40`.
- **Horas en inglés** (`9:04 pm`) en el timeline → formato es-pa `9:04 p. m.` en `a97158a`.
- **Barra flotante no aparecía** con la pestaña en segundo plano (`requestAnimationFrame` se pausa) → reflow forzado en `1ed641e`.

### Verificado en producción
- Migración: **3.384/3.384** pedidos con token.
- `/seguimiento/{token}` → **200** con timeline + badge; token falso y token con formato inválido → **404**.
- API JSON correcta; pedido `en_camino` renderiza `done, done, current, pending, pending`.
- Ticket → **200** con `<svg>` del QR + "Escanea para seguir tu pedido" + URL completa.
- Menú → barra "📍 Mi pedido #49 — 🚗 En camino" con enlace, `translateY(0)` (visible), **0 errores de consola**.
- Páginas `/` y `/checkout` → 200; sin errores nuevos en logs (solo los preexistentes de WAHA/cURL).

### ⚠️ Bug detectado (reportado, pendiente de aprobación)
- **Las reseñas se pegaban al pedido equivocado**: el formulario hace `POST /review/{numero_pedido}` pero `ReviewController::store()` busca `Pedido::where('id', ...)` — como `numero_pedido` es un contador diario (números chicos) y `id` es autoincrement global, **todas las reseñas recientes quedaron atadas a pedidos de junio** (reviews 47–61, verificado en BD). GET sí usa `id`. Fix propuesto: cambiar la acción del form a `$pedido->id`.

## [18-11-2026] — Fix: "Cancelar" en el borrado de pedidos ya no borra igual (v4.7)

### Bug reportado
Al presionar 🗑️ **Eliminar pedido** aparecía el diálogo *"Esta acción no se puede deshacer"*, pero aunque el usuario eligiera **Cancelar**, **el pedido se borraba igual**. Esto causó la pérdida de los pedidos **#10 y #11 del 18/11** (ids 3386 y 3387, verificado con `AUTO_INCREMENT = 3388` vs último id real `3385`).

### Causa raíz
Los botones usaban `onclick="return confirm(...)"` junto a `wire:click` de Livewire: el `confirm()` de JavaScript **no cancela la acción de Livewire** (el listener de Livewire se ejecuta de todas formas). Era un falso seguro — el único guard era el diálogo JS.

### Cambio
- Los 2 botones de eliminar (vista **Lista** y vista **Kanban** de Comandas) ahora usan **`wire:confirm` nativo de Livewire** (el mismo que ya usa "✅ Entregado" en Mis Entregas): Livewire **no despacha la acción** hasta que se confirma. Si el usuario elige Cancelar, **no se borra nada**.
- Verificado que no quedan otros `confirm(` sueltos en el proyecto.

### Nota sobre los pedidos perdidos
- Los pedidos #10 y #11 (18/11) fueron **borrados definitivamente** (borrado físico, no reversible) — no se pueden restaurar desde la BD. Los **tickets impresos** que quedaron en papel sirven para recrearlos manualmente si hacen falta. Los **clientes** de esos pedidos sí siguen intactos (el borrado solo elimina el pedido, sus productos, pagos y puntos).

### Puntos de Restauración
- Tag: `pre-fix-confirm-borrar` (commit `d7765d4`)
- Deploy: commit `24039a3`

### Verificado en producción (pedido de prueba + rollback)
- Vista Lista: 1 botón eliminar con `wire:confirm` nativo, 0 con el patrón viejo ✓
- Vista Kanban: ídem ✓
- `eliminarPedido()` sigue funcionando (pedido de prueba borrado dentro de transacción con rollback) ✓

## [13-11-2026] — Reseñas: detalle con doble click + orden de recientes corregido (v4.6)

### Cambios
- **Doble click en una fila abre el detalle completo** de la reseña: modal con ⭐ puntuación, cliente, teléfono, 🧾 pedido (#, total y estado), fecha, badge de visibilidad y **el comentario entero** (sin recortar, con saltos de línea y texto largo). Botones **Mostrar/Ocultar** y **Cerrar** dentro del modal (también se cierra con Esc o clic fuera). Pista visual debajo de la tabla: *"💡 Doble click sobre una fila para ver el detalle completo"*.
- **Orden "Fecha" corregido**: en Filament el **primer clic** sobre un encabezado ordena `asc`, así que al tocar "Fecha" las reseñas **más recientes se iban a la última página**. Ahora el ciclo es: clic 1 → **más reciente primero** (desc) · clic 2 → más antiguo (asc) · clic 3 → de nuevo recientes.
- Código nuevo: `Reviews::sortTable()` (override con alias de trait), `abrirDetalle()`, `cerrarDetalle()`, `alternarVisibilidadDetalle()`, columna "Fecha" con `data-review-id`, vista `reviews.blade.php` con handler `dblclick` + modal.

### Diagnóstico de "no se ven las reseñas más recientes"
- El orden por defecto de la tabla **sí era correcto** (más reciente arriba, verificado) — el salto al final solo ocurría tras un clic en "Fecha" (ya corregido).
- **La última reseña en la BD es del 25/10**: no es que falte en la tabla, es que **no se están creando**. Se verificó que el flujo funciona: `review_enabled = true`, el link **sí les llega** a los clientes por WhatsApp (3 chats reales de hoy con `https://diegospizzabq.click/review/{id}`), y el formulario carga (HTTP 200). Simplemente desde el 25/10 ningún cliente ha completado uno (las reseñas recientes anteriores eran en su mayoría pruebas propias: Oliver/Vivi).
- Nota: las reseñas se crean con `visible = false` por defecto (las 61 existentes están ocultas); ahora se puede alternar desde el propio modal.

### Puntos de Restauración
- Tag: `pre-detalle-resenas` (commit `930dd69`)
- Deploy: commit `ed9f003`

### Verificado en producción (datos reales, toggle con rollback)
- Vista: `data-review-id` en todas las filas, handler de doble click y pista visual ✓
- Orden por defecto = id 61 (lo más nuevo) · clic 1 sigue en 61 (desc) · clic 2 → id 1 (asc) · clic 3 → 61 ✓
- Doble click → modal con rating 5, cliente, pedido #5 y comentario completo ✓ · Cerrar → `null` ✓
- Alternar visibilidad desde el modal: `false → true` en BD y en el modal, con rollback ✓
- Logs sin errores nuevos tras el deploy ✓

## [13-11-2026] — Ajuste: repartidor solo ve "Mis Entregas" + historial del día completo (v4.5)

### Cambios
- **Navegación del repartidor**: ahora ve **únicamente "🛵 Mis Entregas"**. Se restringieron las dos opciones que se colaban:
  - **"Orden Manual"** (`ManualOrder`): nuevo `canAccess()` → solo admin y cajero (antes cualquier rol podía abrir la página).
  - **"Productos"** (`ProductoResource`): nuevo `canViewAny()` → solo admin y cajero (el cajero conserva su acceso a productos).
- **"✅ Entregados Hoy" en Mis Entregas = historial real del día**: la consulta ahora filtra por `entregado_at = hoy` con estado `entregado` **o** `finalizado`. Antes, cuando el PDV finalizaba el pedido, el repartidor **perdía el registro** de esa entrega (sección vacía). Ejemplo real: Miguel pasó de **1 a 10** entregas visibles y Sebastián de **0 a 8**.
- **Histórico de días anteriores**: mismo criterio (incluye los ya finalizados) — antes también los perdía.
- **Tarjeta de pedido finalizado**: badge **"🎉 Finalizado"** (antes mostraba el estado en crudo) y **sin botones de acción** ("📍 Ya llegué" / "✅ Entregado") — solo se muestran en pedidos activos.

### Puntos de Restauración
- Tag: `pre-ajustes-repartidor` (commit `6450ca8`)
- Deploy: commit `e2ae71e`

### Verificado en producción
- Nav repartidor: **solo "Mis Entregas"** ✓ · Nav cajero: conserva Orden Manual y Productos ✓ · Nav admin: sin cambios (14 opciones) ✓
- Repartidor → `/admin/nuevo-pedido`, `/admin/productos`, `/admin/comandas`: **HTTP 403** ✓ · `/admin/mis-entregas`: **200** ✓
- Entregados Hoy: Miguel **10** (9 finalizados), Sebastián **8** (8 finalizados), Henry 0 ✓
- Botones de acción solo en pedidos activos (botones = activos en los 3 repartidores) ✓
- Logs sin errores nuevos tras el deploy ✓

## [13-11-2026] — Feature: alerta sutil de cambios de estado en el PDV (v4.4)

### Cambios
- **Alerta de cambios de estado en el PDV**: nuevo fetch silencioso cada 5s (`GET /api/pedidos/estados-hoy`) que compara el estado de los pedidos de hoy. Cuando un pedido cambia de estado — sea desde el PDV, desde "🛵 Mis Entregas" del repartidor o por cualquier otro origen —:
  - **Toast discreto** (esquina superior derecha): `🛵 #12 → En Camino` con cliente, icono y color del estado destino. Dura solo 5s, **sin sonido, sin vibración, sin notificación del sistema y sin titilar la pestaña** (a diferencia de la alerta de pedidos nuevos, que es llamativa a propósito).
  - **Destello** (glow 1.5s, repetido a los ~5.5s cuando la tarjeta ya se movió) en la tarjeta que cambió de columna — funciona en vista Kanban y vista Lista (`data-pedido-id` en ambas).
  - Si el cambio lo acaba de hacer el usuario del PDV (botones Aceptar / Enviar / Llegó / Finalizar / Cancelar), **no** muestra el toast — solo el destello de confirmación.
  - Colores por estado: pendiente 🔴 · preparación 🟠 · en camino 🔵 · ha llegado 🟣 · finalizado 🟢 · cancelado ⚪.

### Diagnóstico (mecanismo de notificaciones unificado — verificado, sin cambios)
- **WhatsApp**: `Pedido::saved()` detecta **cualquier** cambio de estado sin importar el origen (PDV `cambiarEstado()` o repartidor `entregue()` usan el mismo `$pedido->update()`). Prueba controlada con spy + rollback en producción: 4/4 ✓
- **Evidencia real 13/11**: 11 entregas por repartidores → 10/10 mensajes "Ha llegado" enviados en el **minuto exacto** del `entregado_at`; el único sin mensaje es un cliente **sin WhatsApp** (WAHA: "recipient is not on WhatsApp" — el envío sí se intentó).
- **BOT**: `sendOrderStatus()` lee el estado directo de la BD (sin caché) → siempre sincronizado.
- **PDV**: `wire:poll.keep-alive.5s` es sintaxis válida de Livewire 4.3 (`keep-alive` mantiene el polling con la pestaña en segundo plano); cero errores de poll en logs.
- Fallos históricos de WhatsApp explicados: números sin WhatsApp + timeouts puntuales de WAHA (01/11, 03/11, 06/11).

### Puntos de Restauración
- Tag: `pre-unificacion-notificaciones` (commit `97a6dc3`)
- Deploy: commit `3ed29a4`

### Verificado en producción (datos de prueba con rollback)
- Blade del PDV renderiza con `data-pedido-id`, JS `pdvVerificarEstados`, fetch `/api/pedidos/estados-hoy` y CSS `pdvGlowEstado` ✓
- Endpoint autenticado: HTTP 200, 25 pedidos de hoy, pedido de prueba presente con estado y cliente ✓
- Sin sesión: HTTP 200 con lista vacía ✓
- Spy de WhatsApp: 0 envíos reales durante las pruebas ✓
- Logs sin errores nuevos tras el deploy; endpoint externo HTTP 200 ✓

## [11-11-2026] — Feature: histórico de entregas del repartidor + quién entregó en el Historial

### Cambios
- **"🛵 Mis Entregas" — nueva sección "📚 Entregados (días anteriores)"**: el repartidor ve sus entregas de días pasados (fecha + hora de entrega y hora de llegada), paginadas de 20 en 20 con botón **"📚 Ver más entregas"**. Los pedidos de hoy siguen en su sección "✅ Entregados Hoy".
- **Historial → modal del pedido**: ahora muestra **"🛵 Entregó: [nombre]"** con la **hora de entrega** (✅) y la **hora de llegada** (📍) cuando el pedido tiene repartidor asignado. Solo aparece en pedidos posteriores al 10-11-2026 (los anteriores no tienen repartidor).

### Puntos de Restauración
- Tag: `pre-historico-entregas` (commit `38692d4`)
- Deploy: commit `02be36f`

### Verificado en producción (datos de prueba con rollback)
- Sección histórica: 3 entregas anteriores visibles con fecha, botón "Ver más" oculto con <20 y `cargarMasHistorial` sube el límite a 40 ✓
- Modal Historial con repartidor: "Entregó: Juan" + hora entrega + hora llegada ✓
- Pedido antiguo sin repartidor: no se muestra la línea ✓
- Logs sin errores nuevos, HTTP 200 ✓

## [10-11-2026] — Feature: métricas por repartidor en Reportes (Fase 4)

### Cambios
- **Nueva tabla "🛵 Métricas por repartidor"** en Reportes (debajo de Tiempos de entrega por fases), con el filtro de período activo: **Repartidor | Entregas | Prom. en ruta | Prom. total | Prom. en puerta**.
  - *En ruta*: en_camino → entregado · *Total*: pedido → entregado · *En puerta*: llegada → entregado
  - Ordenada por número de entregas (de mayor a menor)
- **CSV**: nueva sección **"METRICAS POR REPARTIDOR"** con las mismas columnas.
- Servicio: nuevo `ReporteService::metricasRepartidores()` (solo pedidos entregados con repartidor asignado en el período; el histórico no tiene repartidor).
- Estado vacío: *"Sin pedidos entregados con repartidor asignado en este período"*.

### Puntos de Restauración
- Tag: `pre-metricas-repartidores` (commit `28b74e9`)
- Deploy: commit `3530d1f`

### Verificado en producción
- Servicio con datos de prueba (rollback): 1 repartidor, entregas=1, ruta 40 min ✓
- Tarjeta visible con columnas completas ✓
- CSV: sección + header + fila de datos ✓
- Sin datos → estado vacío en tabla y CSV ✓
- Logs sin errores nuevos, HTTP 200 ✓

## [10-11-2026] — Ajuste: enlace de acceso para repartidores en Configuración

### Cambios
- **Tarjeta "🛵 Enlace para Repartidores"** al inicio de Configuración: muestra la URL de acceso (`/admin`), botón **"📋 Copiar enlace"** (copiado al portapapeles con confirmación) y la nota de que se crean en **Usuarios** con el rol "Repartidor".

### Puntos de Restauración
- Tag: `pre-enlace-repartidores` (commit `1069c38`)
- Deploy: commit `82d5d4c`

## [10-11-2026] — Feature: Módulo de Repartidores (Fases 1-3)

### Cambios
- **Nuevo rol `repartidor`**: opción "Repartidor" en el select de Roles (Usuarios) + badge azul. Puede iniciar sesión en `/admin` pero **solo ve una página: "🛵 Mis Entregas"** (todas las demás quedan bloqueadas: Comandas, Reportes, Historial, Configuración, Clientes, etc.).
- **Migración** `add_repartidor_to_pedidos_table`: columnas `repartidor_id` (FK → users, nullable, `nullOnDelete`) y `llegada_at` (marca "ya llegó"). Sin tocar datos existentes.
- **Asignación en cualquier momento** (admin y cajero): select de repartidor en la tarjeta del Kanban y en la vista Lista de Comandas (también en EditPedido y en el modal de edición de la tabla de Pedidos). Se puede reasignar o quitar cuando quiera. Si aún no hay repartidores creados muestra "🛵 Sin repartidores".
- **Página "🛵 Mis Entregas"** (mobile-first): tarjetas con #pedido, total, cliente, dirección, teléfono y estado, agrupadas en En Ruta / En Preparación / Entregados Hoy, con `wire:poll` automático.
  - Botón **"📍 Ya llegué"** → guarda `llegada_at` sin cambiar estado (nunca se pisa en doble toque).
  - Botón **"✅ Entregado"** → cambia estado a `entregado` con confirmación; `entregado_at` lo dispara el hook existente del modelo.
  - **Seguridad**: solo puede avanzar sus propios pedidos (`pedidoPropio()` filtra por `repartidor_id`).
- **homeUrl dinámico**: repartidor aterriza en `/admin/mis-entregas`, el resto en `/admin/comandas`; el Dashboard redirige al repartidor a Mis Entregas.
- **Métricas por repartidor**: pendiente (Fase 4).

### Puntos de Restauración
- Tag: `pre-modulo-repartidores` (commit `aa47fcd`)
- Deploy: commit `8226675`

### Verificado en producción
- Migración aplicada: columnas `repartidor_id` + `llegada_at` presentes ✓
- `canAccessPanel(repartidor)` = true; `MisEntregas::canAccess` = true; Comandas/Reportes/Historial/Configuración/Usuarios/Pedidos = false ✓
- `homeUrl` repartidor = `/admin/mis-entregas` ✓
- Flujo con rollback: asignar → llegada (doble toque no pisa) → entregado (hook `entregado_at`) → guard de pedido ajeno ✓
- Render Livewire con botones `llegue`/`entregue` + `wire:confirm` ✓
- Logs sin errores, HTTP 200 ✓

## [09-11-2026] — Ajuste: reporte solo con tiempos de entrega por fases

### Cambios
- **Oculta la tarjeta "⏱ Tiempo de entrega"** (promedio/mediana/rápido/lento basado en `fecha_entrega`) — ya no se muestra en Reportes.
- **Renombrada** la tarjeta de fases: "Tiempos por fase" → **"🛵 Tiempos de entrega por fases"**.
- **CSV**: eliminada la columna "Tiempo Entrega (min)" por pedido y la sección "TIEMPO DE ENTREGA"; la sección de fases ahora se llama **"TIEMPOS DE ENTREGA POR FASES"**.
- Limpieza: eliminado `ReporteService::tiemposEntrega()` y la propiedad `tiemposEntrega` de la página (sin usos).

### Puntos de Restauración
- Tag: `pre-ocultar-tiempos-entrega` (commit `fe40dc5`)
- Deploy: commit `ffc416f`

## [09-11-2026] — Feature: tiempos por fase de entrega (preparación, ruta, total)

### Cambios
- **Migración** `add_fases_entrega_to_pedidos_table`: 2 columnas nuevas en `pedidos`:
  - `en_camino_at` — se registra al pasar a "En Camino"
  - `entregado_at` — se registra al pasar a "Ha Llegado"
  - **Backfill automático**: `entregado_at = fecha_entrega` en los 3.096 pedidos históricos finalizados (fecha_entrega no se toca).
- **Punto único de captura**: hook `updating` en el modelo `Pedido` — cubre `cambiarEstado()` (PDV y modal), el modal de edición de Historial y el form de EditPedido (los 3 caminos que cambian estado). No se resetea si se marca dos veces.
- **Nueva tarjeta "🛵 Tiempos por fase"** en Reportes:
  - 🍳 **Preparación** = en_camino_at − created_at
  - 🛵 **En ruta** = entregado_at − en_camino_at
  - ⏱️ **Total entrega** = entregado_at − created_at
  - Promedio + mediana + pedidos medidos por fase; respeta el filtro de período.
  - Histórico sin fases muestra "Sin datos aún — se mide desde ahora" (en_camino_at no es reconstructible).
- **CSV**: nueva sección "TIEMPOS POR FASE" (Fase / Pedidos / Promedio / Mediana).

### Notas
- No existe columna `tipo_servicio` en la BD: las métricas aplican a **todos** los pedidos (web y PDV).
- Verificado en prod: backfill 3.096/3.096, hook OK (test transaccional con rollback), total histórico 58 min prom / 53 mediana (coincide con la tarjeta anterior), 30d: 689 pedidos 51/48.

### Puntos de Restauración
- Tag: `pre-tiempos-fases` (commit `191999e`)
- Deploy: commit `4a4f067`

## [09-11-2026] — Feature: tiempo promedio de entrega en Reportes

### Cambios
- **Nueva tarjeta "⏱ Tiempo de entrega"** en **Ventas → Reportes** (debajo de Venta Total / Pedidos / Precio Promedio):
  - **Promedio**, **Mediana**, **Más rápido**, **Más lento** y **Pedidos medidos** — todo en minutos.
  - Respeta el filtro de período del reporte (hoy, ayer, 7 días, 30 días, personalizado).
  - Mide `fecha_entrega - created_at` en pedidos finalizados (dato ya existente, sin migración).
  - Si no hay pedidos finalizados en el período muestra mensaje "Sin datos".
- **CSV export**:
  - Nueva columna **"Tiempo Entrega (min)"** por cada pedido.
  - Nueva sección **TIEMPO DE ENTREGA** en el resumen (Pedidos Medidos, Promedio, Mediana, Más Rápido, Más Lento).
- Nuevo método compartido `ReporteService::tiemposEntrega()` (promedio + mediana calculada en PHP).

### Datos de referencia (producción)
- Histórico: 3.096 pedidos — promedio **57 min**, mediana 53 min.
- Últimos 30 días: 689 pedidos — promedio **50 min**, mediana 47 min.

### Puntos de Restauración
- Tag: `pre-tiempos-entrega` (commit `2fdd326`)
- Deploy: commit `648b3cc`

## [03-11-2026] — Mejora: botón "Volver" en el topbar

### Cambios
- Botón **"← Volver"** en el inicio del topbar (`panels::topbar.start`), siempre visible aunque el menú lateral esté contraído y también en móvil/PWA.
- Comportamiento: usa el historial del navegador (`history.back()`) solo si hay una página anterior del mismo sitio; si no, redirige al inicio (`/admin/comandas`).
- Se oculta automáticamente en la página de inicio para evitar un "atrás" inútil.
- En escritorio muestra ícono + "Volver"; en pantallas pequeñas solo el ícono (con tooltip).

### Puntos de Restauración
- Tag: `pre-boton-volver` (commit `a6f2d4e`)
- Deploy: commit `af69107`

## [02-11-2026] — Mejora: ocultar buscador global del panel

### Cambios
- Desactivado el buscador global del topbar en el panel de administración con `->globalSearch(false)` en `AdminPanelProvider`.
- Ya no aparece el campo de búsqueda en el banner superior de la consola.

### Puntos de Restauración
- Tag: `pre-ocultar-buscador` (commit `37f5e76`)
- Deploy: commit `0c52f67`

## [02-11-2026] — Feature: selector de mes en el resumen de Clientes

### Cambios
- **Filtro de mes** en la tarjeta de resumen de **Ventas → Clientes**:
  - Selector de mes (`input type="month"`), botones ‹ / › y botón "Mes actual".
  - El ranking, los clientes nuevos y el % de facturación se recalculan para el mes elegido.
  - No permite avanzar a meses futuros.
- Ahora se puede consultar el top de clientes y los nuevos clientes de cualquier mes anterior.

### Puntos de Restauración
- Tag: `pre-filtro-clientes-mes` (commit `a160a38`)
- Deploy: commit `ae53eeb`

## [02-11-2026] — Feature: resumen y ranking mensual en Clientes

### Cambios
- **Nueva tarjeta de métricas** en **Ventas → Clientes**:
  - Clientes totales registrados.
  - Clientes nuevos del mes en curso (con referencia del mes anterior completo).
  - Facturación de los Top 10 clientes del mes y qué % representa de las ventas del mes.
- **Ranking "Clientes que más pidieron — [mes]"**: top 10 por número de pedidos (desempate por dinero), con pedidos, dinero generado, % de las ventas del mes y barra comparativa. El nombre enlaza a la vista del cliente.
- Solo cuenta pedidos no cancelados del mes en curso. Implementado como header widget (`ClientesResumenWidget`), sin tocar la tabla de clientes existente.

### Puntos de Restauración
- Tag: `pre-fix-ranking-clientes` (commit `16cfebc`)
- Deploy: commits `4dd36f5` + `b5d3df4`

## [02-11-2026] — Fix: exportación CSV de Reportes + desglose mes a mes

### Problema
Al pulsar el botón CSV en Reportes aparecía "error al cargar la página". El botón usaba `wire:click="exportarCSV()"` y el método devolvía un `Response`, que Livewire no puede manejar como descarga.

### Cambios
- **Nueva ruta GET** `GET /admin/reportes/exportar` (`admin.reportes.exportar`) → `ReporteExportController@exportar`. Descarga por URL real, sin pasar por Livewire.
- **`ReporteService`** (nuevo): centraliza el rango de fechas, las comparativas (semana martes→lunes, mes, acumulado anual) y el desglose mensual, para que la pantalla y el CSV calculen exactamente igual.
- **Exportación CSV**: incluye detalle de pedidos, resumen, comparativas y nueva sección **DESGLOSE MES A MES (últimos 12 meses)** con pedidos, ventas, promedio y variación. BOM UTF-8 + separador `;` (abre bien en Excel).
- **Reportes**: nueva tarjeta **"Cómo vamos mes a mes"** con los últimos 12 meses, barras relativas de ventas, promedio por pedido y variación vs mes anterior. El mes en curso se marca con etiqueta "en curso".
- Corregido `cliente_id` en el `select()` del CSV para que aparezcan los nombres de los clientes (antes salía "N/A").

### Puntos de Restauración
- Tag: `pre-fix-csv-mes-a-mes` (commit `8eb1ba2`)
- Deploy: commits `8a52d24` + `382cd60`

## [02-11-2026] — Fix: efectivo del Historial no cuadraba con Cierre de Caja (pedidos mixtos)

### Problema
El efectivo mostrado en el Historial de Pedidos no coincidía con el del Cierre de Caja. Ej. domingo 01-nov: cierre $230.300 vs historial $210.300 (diferencia $20.000).

### Causa raíz
`HistorialPedidos::filtrar()` agrupaba por `pedido.metodo_pago`. Los pedidos con `metodo_pago = 'mixto'` no caían en ninguna de las 3 tarjetas (efectivo/tarjeta/transferencia), solo en el total general. El pedido #4 del 01-nov tenía $20.000 efectivo + $6.000 transferencia y no se desglosaba.

### Cambios
- **`HistorialPedidos.php`**: las tarjetas por método ahora suman **pagos confirmados agrupados por `pagos.metodo`** (igual que el Cierre), sobre los pedidos del rango filtrado. Los pagos mixtos se reparten correctamente en efectivo/tarjeta/transferencia.
- Verificado: 0 pedidos sin pago completo y 0 pagos cruzados entre días en los últimos 30 días, por lo que las 3 tarjetas cuadran exactamente con el total.

### Puntos de Restauración
- Tag: `pre-fix-historial-efectivo-mixto` (commit `4ad9eb5`)
- Deploy: commit `3923442`

## [13-10-2026] — Feature: banner del menú personalizable + hero reducido

### Cambios
- **Migración**: columnas `banner_tipo` (defecto/imagen/color) y `banner_color` en `negocio_settings`
- **Configuración**: 3 botones para elegir tipo de banner — por defecto (foto actual), imagen personalizada (upload), o color sólido (selector de color)
- **Menú del cliente**: renderiza el banner según tipo seleccionado con overlay de legibilidad
- **Hero reducido**: padding `py-5 sm:py-7` (antes `py-8 sm:py-12`), gaps reducidos — el banner ocupa menos pantalla

### Puntos de Restauración
- Tag: `pre-fix-banner-custom` (commit `45492ff`)
- Deploy: commit `89cc5d7`, migración batch 16

## [12-10-2026] — Feature: horario en AM/PM + mensaje de próxima apertura

### Cambios
- **`NegocioSetting::formatHora()`** (nuevo): convierte `HH:MM` a formato AM/PM (`11:00 AM`, `11:00 PM`)
- **`NegocioSetting::getNextOpening()`** (nuevo): calcula cuándo abre la tienda — "hoy" si es día laboral antes de apertura, o el próximo día laboral ("mañana" o nombre del día)
- **Globo admin**: muestra horario en AM/PM — "🟢 Menú Digital: Abierto — Lunes 11:00 AM a 11:00 PM"
- **Menú cliente**: horarios en AM/PM + mensaje mejorado cuando está cerrado: "⏰ Cerrado — Abre hoy a las 11:00 AM" o "⏰ Cerrado — Abre mañana a las 11:00 AM"

### Puntos de Restauración
- Tag: `pre-fix-horario-display` (commit `45b478b`)
- Deploy: commit `2840969`

## [12-10-2026] — Fix: reporte semanal mostraba $0 los lunes

### Problema
Los lunes, la comparativa semanal mostraba "Esta semana: $0" y todas las ventas aparecían como "Semana anterior".

### Causa raíz
`startOfWeek()` devuelve lunes. El código hacía `->addDay()` para llegar al martes, pero los lunes eso daba el martes DEL DÍA SIGUIENTE — la "semana actual" quedaba en el futuro y las ventas del día (y de toda la semana) se contaban como "semana anterior".

### Cambios
- **`Reportes.php`**: cálculo corregido con `((dayOfWeek + 5) % 7)` para encontrar el martes más reciente ≤ hoy, sin importar el día de la semana. Funciona correctamente lunes a domingo.

### Puntos de Restauración
- Tag: `pre-fix-reporte-semanal` (commit `4037f56`)
- Deploy: commit `19277b6`

## [12-10-2026] — Fix: WhatsApp mostraba "Generando QR" aunque la sesión estaba activa

### Problema
El chatbot mostraba "Generando código QR, esperá unos segundos..." indefinidamente aunque la sesión de WhatsApp estaba funcionando (mensajes entraban y salían normalmente).

### Causa raíz
WAHA se queda "stuck" en status `STARTING` aunque internamente ya está autenticado y conectado (`engine.connected: true`, `me` con datos). La app solo reconocía `WORKING`/`CONNECTED` como "conectado", así que `STARTING` se mostraba como desconectado.

### Cambios
- **`WhatsAppService::getStatus()`**: `STARTING` con `me` autenticado ahora se trata como `CONNECTED` — la sesión funciona aunque WAHA no haya actualizado su status
- **`waha-recover.sh`** (mejorado): detecta `STARTING` stuck — si el engine reporta `connected: true`, envía un sendText dummy para forzar la transición a `WORKING`. Si no funciona en 3 ciclos (~6 min), hace restart completo de la sesión

### Puntos de Restauración
- Tag: `pre-fix-waha-status` (commit `59d2f4b`)
- Deploy: commit `6433f06`

## [11-10-2026] — Fix: tickets impresos sin productos + doble impresión

### Problema
Tickets impresos ocasionalmente sin productos (o con pocos). La BD estaba limpia — todos los pedidos tenían sus productos. También había doble diálogo de impresión (mismo pedido 2-3x en logs de nginx).

### Causa raíz
1. **Race condition**: `Checkout.php` y `ManualOrder.php` hacían `Pedido::create()` primero (visible al polling de 5s), luego el loop de `PedidoProducto::create()`, sin `DB::transaction`. El poll podía dispararse en la brecha → ticket impreso con 0 productos. La BD después quedaba correcta.
2. **Doble auto-print**: `ticket.blade.php` tenía `window.onload` + 1s → `window.print()`, Y `comandas.blade.php` tenía `iframe.onload` + 500ms → `iframe.contentWindow.print()`. Ambos disparaban → diálogo duplicado.

### Cambios
- **`DB::transaction`** en `Checkout.php` y `ManualOrder.php`: `Pedido::create()` + `PedidoProducto::create()` + `Pago::create()` ahora son atómicos. El pedido no es visible hasta que la transacción confirma con todos los productos
- **`ticket.blade.php`**: auto-print solo cuando NO está en iframe (`window.self === window.top`). El iframe de PDV maneja su propia impresión; las reimpresiones manuales (`window.open`) siguen auto-imprimiendo

### Puntos de Restauración
- Tag: `pre-fix-ticket-race` (commit `e4f82d5`)
- Deploy: commit `564fdc7`

## [10-10-2026] — Feature: cambiar método de pago desde modal sin registrar pago

### Cambios
- **`guardarMetodoPago()`** (nuevo en Comandas.php): actualiza `pedido->metodo_pago` sin crear un registro de pago. Solo disponible cuando no hay pagos confirmados en el pedido
- **Botón 💾** en el modal de pago: aparece al lado del select de método cuando el método seleccionado difiere del actual y no hay pagos registrados
- El cierre automático del modal al hacer click en "💾 Guardar" (`aplicarCambios`) ya existía desde septiembre (commit `8c8c59d`) — no se modificó

### Puntos de Restauración
- Tag: `pre-fix-metodo-pago-modal` (commit `869fb7b`)
- Deploy: commit `decd009`, contenedor imagen `c8d5a63`

## [30-09-2026] — Fix: chatbot desconectado y QR no cargaba + auto-actualización WAHA

### Problema
El chatbot se desconectó y al generar un nuevo QR no cargaba. En los logs: `Client outdated (405) connect failure` — WhatsApp rechazaba la conexión porque la imagen de WAHA era del 26-may-2026.

### Causa raíz
WhatsApp actualiza su protocolo periódicamente y rechaza clientes viejos (error 405 "client outdated"). La imagen `devlikeapro/waha:latest` no se había actualizado en 4 meses → el QR **nunca se genera** porque WhatsApp rechaza antes del intercambio.

### Cambios
- **Imagen actualizada**: `63263ba82ef6` (26-may) → `25a2d6f5d249` (22-sep-2026), contenedor recreado
- **`waha-autoupdate.sh`** (nuevo): cron semanal domingos 4AM — compara hash de la imagen, si cambió hace `docker compose up -d --force-recreate waha`
- **`waha-recover.sh`** (nuevo): recupera sesión FAILED/STOPPED/borrada (stop + start limpio)
- **`waha-watchdog.sh`** (mejorado): ahora llama a `waha-recover.sh` — el viejo hacía `POST /sessions/start` que devolvía 422 "already started" con sesiones FAILED, nunca se recuperaban

### Automatización (no requiere intervención manual)
| Cron | Frecuencia | Qué hace |
|---|---|---|
| `waha-watchdog.sh` | cada 2 min | Recupera sesión caída (FAILED/STOPPED) |
| `waha-autoupdate.sh` | domingos 4AM | Actualiza imagen WAHA si hay nueva versión |

### Notas de diagnóstico
- **Endpoint QR correcto**: `GET /api/default/auth/qr?format=image` (NO `/api/sessions/default/auth/qr` — devuelve 404)
- **Slowness percibida**: cuando WAHA está caído, cada `sendText` cuelga ~10s → el sitio se siente lento. Con WAHA sano, no ocurre. El servidor en sí estaba sano (CPU 2%, RAM libre)
- **Pull de imagen lento**: pueden atascarse pulls concurrentes de Docker; matar y reintentar con un solo pull
- **WAHA_API_KEY**: `diegospizza-waha-2026` (env en docker-compose)
- **Sesión QR expira** (~2-3 min): si expira, watchdog la reinicia sola

### Puntos de Restauración
- `v2.4` — fix round() EditPedido
- Imagen anterior WAHA: `63263ba82ef6` (se puede volver con `docker compose up -d --force-recreate waha` tras editar tag)

## [23-09-2026] — Fix: no se podían agregar productos a pedidos en preparación (v2.4)

### Problema
Al intentar sumar cantidad (+) o agregar un producto ya existente en un pedido "en preparación", salía **"error al cargar la página"**.

### Causa raíz
`round()` en PHP acepta máximo 3 argumentos (valor, precisión, modo). El código pasaba 4: `round($x, 0, ',', '.')`. PHP lanzaba `ArgumentCountError: round() expects at most 3 arguments, 4 given` en cada clic de cantidad o agregar producto.

### Cambios
- **EditPedido.php** — 4 ocurrencias corregidas (`round($x, 0)`):
  - `agregarProducto()` línea 180 — sumar producto duplicado
  - `cambiarCantidad()` línea 251 — botones +/− de cantidad
  - `recalcularSubtotalForm()` línea 281 — descuento porcentaje
  - línea 339 — descuento porcentaje en save

### Verificación
- `php -l` OK; contenedor Docker reconstruido con imagen nueva (`6aa69ef`); sitio 200; logs sin errores

### Puntos de Restauración
- `v2.4` — fix aplicado y desplegado
- `v2.4-pre-fix-round` — estado previo
- `v2.4-deployed` — tag post-deploy

## [20-09-2026] — Fix Reseñas + Fix Descuento Doble + Reporte Comparativo + WAHA Persistencia

### Problema
El campo `total` en BD ya incluye descuentos (`subtotal - descuento_puntos - descuento_manual`), pero las vistas lo estaban restando doble, mostrando valores incorrectos en PDV, historial, kanban, estadísticas y modal de pago.

### Cambios - Fix Reseñas (v2.2)
- **Ruta corregida**: `/review/{numero}` → `/review/{pedido}` (usa ID único del pedido)
- **ReviewController**: busca por `id` en vez de `numero_pedido` (que se resetea diariamente)
- **Pedido.php**: genera link WhatsApp con `$this->id` en vez de `$this->numero_pedido`
- **Causa raíz**: `numero_pedido` no es único — el #1 ha aparecido 83 veces. Al buscar `/review/17`, el sistema encontraba el pedido más viejo, no el del cliente

### Cambios - Reporte Comparativo (v2.1)
- **Comparativa semanal**: Esta semana vs semana anterior (martes-lunes) con porcentaje y flecha ↑↓
- **Comparativa mensual**: Este mes vs mes anterior con porcentaje y flecha ↑↓
- **Acumulado anual**: Total desde enero + promedio mensual + total pedidos + meses con datos
- **Exportar CSV**: Botón verde con todos los pedidos del período + resumen

### Cambios - Fix Descuento Doble (v1.9)
- **Comandas.php**: `totalPedido` ahora usa `pedido->subtotal` (base sin descuentos) en vez de `pedido->total`
- **Comandas.php**: `pagoCompleto()`, `pagoParcial()`, `finalizarDesdeModal()` usan `pedido->total` directo
- **Comandas.php**: `guardarDescuento()` ahora actualiza `total` en BD al aplicar/quitar descuento manual
- **Comandas.php**: `quitarDescuento()` ahora actualiza `total` en BD
- **HistorialPedidos.php**: `detalleTotal` y stats usan `pedido->total` directo
- **Blades** (comandas, kanban, historial, vista cliente): todos usan `pedido->total` directo sin recalcular
- **Pedido #5**: corregido manualmente en BD (total ajustado a 35400)

### Cambios - WAHA WhatsApp (v1.7-v1.8)
- **Volumen corregido**: mount de `/app/sessions` a `/app/.sessions` (con punto) para persistir sesiones
- **Watchdog cron**: script cada 2 minutos auto-inicia sesión si se cae
- **Healthcheck**: docker-compose con healthcheck para WAHA
- **API correcta**: `POST /api/sessions/start` (deprecated upsert+start) en vez de crear + iniciar por separado

### Puntos de Restauración
- `v1.9.1` — Fix guardarDescuento actualiza total en BD
- `v1.9` — Fix descuento doble en todas las vistas
- `v1.8` — Pre-fix descuento doble
- `v1.7` — Vista de cliente

---

### Resumen
Se restauró la sección de **detalle de cliente** en admin, que había sido eliminada por un fix anterior. La página muestra datos personales, dirección, estadísticas de fidelidad y el historial completo de pedidos y puntos. Se documentó el proceso completo de fixes de Filament v5.

### Cambios

- **Botón "Ver" en tabla de clientes** (`ClientesTable.php`): acción `ViewAction` con icono 👁 y etiqueta "Ver" en la columna de acciones
- **Nueva página ViewCliente** (`ViewCliente.php`): extiende `Filament\Resources\Pages\Page`, carga datos del cliente, estadísticas y relaciones en `mount()`
- **Blade propio** (`view-cliente.blade.php`): diseño manual con inline styles, sin depender de infolists de Filament
  - Sección datos: nombre, teléfono, email, clasificación (badge coloreado)
  - Sección dirección: conjunto, torre, apto, dirección completa
  - Estadísticas: total pedidos, monto total, puntos ganados, puntos canjeados
  - Historial de pedidos: tabla con #, fecha, estado (badge), total real (con descuentos), método pago, origen
  - Historial de puntos: tabla con fecha, puntos (+/-), concepto, pedido asociado

### Fixes Técnicos Filament v5
- `infolist()` espera `Filament\Schemas\Schema` (no `Filament\Infolists\Infolist`) — corregido 2 veces
- `$view` en `Filament\Resources\Pages\Page` es **non-static** — declararlo como `static` causa fatal error
- ViewRecord con infolists nativos causaba errores de compatibilidad → se optó por página Livewire con blade propio

### Puntos de Restauración
- `v1.7` — ClienteView con secciones completas
- `v1.6` — Pre-revisión sección clientes
- `v1.5` — Pre-detalle-whatsapp

---

## [05-06-2026] — Descuentos Reflejados en Toda la App + Mejoras Modal Pago

### Resumen
Se garantizó que los descuentos aplicados se reflejen correctamente en **todas las vistas** de la app: lista del historial, modal de detalle, estadísticas, PDV (comandas), tablero de pedidos y editar pedido. También se mejoró el flujo del modal de pago.

### Cambios en Modal de Pago (PDV — Comandas)
- **Botón "Guardar" compacto**: ya no ocupa todo el ancho del modal, está centrado con tamaño normal
- **Botón × para quitar descuento**: cuando hay un descuento aplicado, aparece una fila estilo "pago" con fondo rojo mostrando el monto, tipo y botón × para eliminarlo
- **Cierre automático**: al hacer clic en "Guardar", el modal se cierra automáticamente y se actualiza la lista del PDV
- **Evento `pedidoActualizado`**: se dispara al quitar descuento para refrescar la lista

### Cambios en Editar Pedido (`EditPedido.php`)
- **`cargarDescuentoExistente()`**: al abrir "Editar Pedido" ahora carga el descuento existente desde la BD (antes siempre mostraba 0)
- **Botón × para quitar descuento**: igual que en el PDV, muestra el descuento aplicado con opción de eliminarlo
- **`quitarDescuento()`**: método que resetea el descuento y actualiza la BD

### Cambios en Historial de Pedidos (`HistorialPedidos.php`)
- **Modal de detalle**: ahora calcula `Total = total_original - descuento_puntos - descuento_manual`
- **Estadísticas** (Total Ventas, Efectivo, Tarjeta, Transferencia): ahora suman el valor real de cada pedido después de descuentos
- **Lista de pedidos**: la columna TOTAL muestra el valor real con descuentos aplicados

### Cambios en PDV Comandas (`comandas.blade.php`)
- **Lista y Kanban**: muestran el total real restando `descuento_puntos` y `descuento_manual`

### Cambios en Tablero de Pedidos (`pedidos-board.blade.php`)
- **Las 3 columnas** (Recibidos, Preparación, En Camino): muestran el total real con descuentos

### Puntos de Restauración
- `restore-point-pre-quitar-descuento`
- `restore-point-pre-cerrar-modal-guardar`

---

## [02-06-2026] — Fix Seguridad Finalizar Pedido (Admin + Cajero)

### Regla Única
Ni admin ni cajero pueden finalizar un pedido desde el PDV si no tiene pago registrado. Solo se permite finalizar desde el estado "Ha Llegado" (entregado) y con pago completo.

### Capas de protección (7 niveles)

| # | Capa | Archivo | Qué hace |
|---|------|---------|----------|
| 1 | Kanban blade | `comandas.blade.php` | Botón "✅ Finalizar" solo visible si `$pedido['pago_completo']` es true |
| 2 | Vista Lista blade | `comandas.blade.php` | Botón con `wire:click.stop` (evita doble disparo con `editarPedido`) |
| 3 | `finalizarPedido()` | `Comandas.php` | Verifica estado = entregado + pago completo antes de actualizar |
| 4 | `finalizarDesdeModal()` | `Comandas.php` | Ahora también verifica `pagoCompleto()` antes de actualizar (antes solo confiaba en el modal) |
| 5 | `pagoCompleto()` | `Comandas.php` | Retorna solo si `$total > 0 && $totalPagado >= $total` |
| 6 | `Pedido::saving()` hook | `Pedido.php` | Bloquea cualquier save a `finalizado` si estado anterior ≠ entregado o pago incompleto |
| 7 | Dropdown estado | `PedidoForm.php` | Se eliminó `finalizado` de las opciones del Select |

### Bypass corregido
El bypass más crítico era en **vista Lista**: los botones usaban `wire:click` sin `.stop`, y el row tenía `wire:click="editarPedido()"`. Al hacer clic en un botón se disparaban **dos** Livewire requests simultáneos — la acción del botón (ej: `cambiarEstado`) y `editarPedido()` que abría el modal con "🎉 Finalizar Pedido". Se corrigió agregando `.stop` a todos los botones y eliminando el `onclick="event.stopPropagation()"` que no funcionaba con Livewire.

### Diferencia clave encontrada
`finalizarDesdeModal()` no verificaba pago — solo confiaba en que el modal mostraba el botón. Si por algún motivo `$restante <= 0` (total = 0, descuento 100%), el botón aparecía y finalizaba sin verificar nada. Ahora llama a `pagoCompleto()` antes de actualizar.

---

## [18-05-2026] — Diseño OlaClick + Fixes Admin

### Mejoras Visuales
- Menú público: diseño claro OlaClick (fondo blanco, acento naranja `#FF8D08`, Poppins)
- Carrito rediseñado con tema claro y acento naranja
- PDV: tarjetas kanban más legibles con inline styles
- Historial: tabla con badges, filtros, stats con degradados
- Ticket 57mm: clipping corregido (`@page margin: 0 4.5mm`, body 48mm)

### Correcciones
- Horario: `format('l')` devolvía inglés → `now()->locale('es')->dayName`
- Imagen producto: FileUpload guardaba en disco `local` → `public`
- Configuración: envuelta en `<x-filament-panels::page>`, corregido `$navigationGroup`
- CSS: eliminado `viteTheme`, vistas migradas a inline styles

### Técnico
- `.env`: `APP_ENV=production`
- Assets compilados con `npm run build`

## [27-05-2026] — Loyalty Program, Pago Transferencia, Roles, Refactor PDV

### Flujo de Estados (Pedidos)
- Nuevo flujo: `pendiente_pago → en_proceso → en_camino → entregado (ha_llegado) → finalizado`
- Eliminado estado `pendiente` (recepción)
- Aceptar va directo a "En Preparación"; nuevo "Ha Llegado" antes de Finalizar
- PDV Kanban: columnas En Preparación, Ha Llegado

### Impresión
- Restaurado `window.open('/admin/ticket/' + id)` — impresión vía navegador
- Eliminado agente Node/ESC/POS
- Ticket: auto-print + auto-close

### Roles y Acceso
- Roles: `admin` / `cajero` en columna `role` de users
- Cajero: acceso a PDV, Orden Manual, Productos, Historial (hoy, sin stats)
- Cajero no puede aplicar descuentos (ni puntos ni manual)
- Password reset habilitado: `/admin/password-reset/request`, `/admin/password-reset/reset`
- Profile page personalizada: solo cambio de clave ("Cambiar Clave")

### Mitad y Mitad
- Label: "* Solo aplica para pizza de tamaño Mediana" en selector de sabores
- PDV display: "Pizza Mediana Mitad y Mitad [sabor1 / sabor2]"
- Precio = max(Mediana/Mediano de ambos sabores)

### Notificaciones
- Fix: reemplazado `$this->dispatch()` + `window.addEventListener` por `$this->js()` llamando `window.procesarNuevosPedidos()` (bypass bug eventos Livewire 4)
- Eliminado `pdvInitAudio()` (causaba ReferenceError que rompía scripts)
- Sonido, toast y flash en JS global

### Modal de Pago (Comandas)
- Rediseñado: 600px, muestra items del pedido
- Descuento manual: tipo fijo o porcentaje, auto-recalcula vía `updatedDescuentoTipo/Valor`
- Edición de datos del cliente (nombre, teléfono, conjunto, torre, apto)
- Método de pago default desde `pedido.metodo_pago`
- Sin cambio de estado dentro del modal

### Programa de Fidelidad
- **Nueva página admin**: `/admin/fidelidad`
  - Tasa de acumulación configurable: "Por cada $___ que gaste → ___ punto(s)"
  - CRUD de niveles de recompensa (puntos → % o $ descuento)
  - Almacenado como JSON en `negocio_settings`
- **Checkout**: earn rate usa fórmula configurable
- **Checkout**: cliente elige recompensa manualmente (radio buttons)
- **Canje**: deduce puntos exactos del tier seleccionado
- **ManualOrder**: gana puntos usando fórmula configurable
- Configuración: sección de puntos reemplazada por link a Fidelidad

### Métodos de Pago Activables
- Nuevo campo `metodos_pago_activos` (JSON) en `negocio_settings`
- Helper `NegocioSetting::getActivePaymentMethods()`
- Configuración: toggles switch para activar/desactivar (mínimo 1)
- Checkout, Orden Manual, Comandas, EditPedido: filtran métodos activos
- Validaciones dinámicas en todos los forms

### Transferencia — Datos en Confirmación
- Checkout al seleccionar Transferencia: al confirmar pedido muestra cuentas (Llave, Nequi, Daviplata)
- Botón "Enviar comprobante" → WhatsApp con mensaje del pedido
- Efectivo/Tarjeta: botón "Enviar mensaje al Restaurante" con resumen completo

### Origen (WEB vs PDV)
- `origen` columna en pedidos: `'web'` (online) / `'pdv'` (manual)
- Estado inicial de todos los pedidos: `pendiente_pago`

### Varios
- Checkout: teléfono antes que nombre
- Notas opcionales mejoradas
- Docker + Nginx config ready
- NegocioSetting: casts para JSON arrays y booleanos
