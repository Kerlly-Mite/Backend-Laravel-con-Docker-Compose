<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Model;

/**
 * Bitácora de auditoría. Registra quién hizo qué, sobre qué registro, desde qué IP y cuándo.
 * Se usa desde controladores y servicios: $auditor->registrar('libro.actualizado', $libro, [...]).
 */
class Auditor
{
    public function __construct(private TenantManager $tenants)
    {
    }

    /** @param array<string, mixed> $detalle */
    public function registrar(string $accion, ?Model $entidad = null, array $detalle = [], ?int $userId = null, ?int $tenantId = null): Auditoria
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return Auditoria::create([
            'tenant_id' => $tenantId ?? $entidad?->getAttribute('tenant_id') ?? $this->tenants->id(),
            'user_id' => $userId ?? $request?->user()?->id,
            'accion' => $accion,
            'entidad' => $entidad ? strtolower(class_basename($entidad)) : null,
            'entidad_id' => $entidad?->getKey(),
            'detalle' => $detalle ?: null,
            'ip' => $request?->ip(),
        ]);
    }

    /**
     * Diferencias antes/después de un modelo recién guardado: ['precio' => ['antes' => 10, 'despues' => 12]].
     *
     * @param array<string, mixed> $antes
     * @return array<string, array{antes: mixed, despues: mixed}>
     */
    public static function cambios(array $antes, Model $modelo): array
    {
        $cambios = [];
        foreach ($modelo->getChanges() as $campo => $valor) {
            if (in_array($campo, ['updated_at', 'created_at'], true)) {
                continue;
            }
            $cambios[$campo] = ['antes' => $antes[$campo] ?? null, 'despues' => $valor];
        }

        return $cambios;
    }
}
