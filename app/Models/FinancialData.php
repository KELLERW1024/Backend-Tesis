<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;


// motor de cálculo

class FinancialData extends Model
{
    protected $table = 'financial_data';

    public const PROPUESTO = 'propuesto';
    public const CONFIRMADO = 'confirmado';
    public const CAMBIO_RESPUESTA = 'cambio_respuesta';

    protected $fillable = [
        'conversation_id',
        'grupo',
        'subgrupo',
        'concepto',
        'parent_id',
        'valor',
        'texto',
        'cantidad',
        'unidad',
        'frecuencia',
        'periodo',
        'vida_util_anios',
        'horas_dia',
        'dias_mes',
        'tasa',
        'plazo_meses',
        'gracia_meses',
        'fuente',
        'question_id',
        'estado',
        'valor_propuesto',
        'orden',
        'igv',
    ];

    protected $casts = [
        'valor' => 'float',
        'cantidad' => 'float',
        'vida_util_anios' => 'float',
        'horas_dia' => 'float',
        'dias_mes' => 'float',
        'tasa' => 'float',
        'valor_propuesto' => 'float',
        'periodo' => 'integer',
        'plazo_meses' => 'integer',
        'gracia_meses' => 'integer',
        'orden' => 'integer',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    // Producto al que pertenece (ventas, insumos y costos variables)
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
