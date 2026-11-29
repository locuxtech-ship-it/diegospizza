<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    protected $fillable = [
        'categoria_id',
        'nombre',
        'slug',
        'descripcion',
        'precio',
        'stock',
        'imagen',
        'ingredientes',
        'disponible',
        'es_personalizable',
        'orden',
    ];

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'stock' => 'integer',
            'disponible' => 'boolean',
            'es_personalizable' => 'boolean',
        ];
    }

    /**
     * Producto agotado: tiene control de stock (no NULL) y no quedan unidades.
     */
    public function getAgotadoAttribute(): bool
    {
        return $this->stock !== null && $this->stock <= 0;
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductoVariant::class)->orderBy('orden');
    }
}
