<?php

declare(strict_types=1);

namespace App\Application\Port\Out\Batch;

interface DispatchRecipientRepository
{
    /**
     * Destinatarios con correo de los paquetes del lote.
     *
     * @return list<array{nombres: string, correo: string, tracking: string}>
     */
    public function recipientsOf(int $batchId): array;
}
