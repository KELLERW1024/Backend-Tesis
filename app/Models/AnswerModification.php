<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Un cambio que hizo el estudiante en una respuesta y su propagación al resto del plan
class AnswerModification extends Model
{
    protected $table = 'answer_modifications';

    public const PROCESANDO = 'procesando';
    public const LISTO = 'listo';
    public const FALLO = 'fallo';

    protected $fillable = [
        'conversation_id',
        'question_id',
        'estado',
        'paso',
        'cambios',
        'detalle',
        'error',
        'terminado_en',
    ];

    protected $casts = [
        'cambios' => 'array',
        'detalle' => 'array',
        'terminado_en' => 'datetime',
    ];

    // Un proceso que lleva más de esto sin terminar se considera caído (no bloquea para siempre la conversación)
    public const VENCE_MINUTOS = 15;

    // ¿Hay un cambio en curso en esta conversación? (bloquea otras respuestas mientras se actualiza el plan)
    public static function inProgress(int $conversationId): bool
    {
        return static::where('conversation_id', $conversationId)
            ->where('estado', self::PROCESANDO)
            ->where('created_at', '>=', now()->subMinutes(self::VENCE_MINUTOS))
            ->exists();
    }
}
