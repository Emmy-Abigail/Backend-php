<?php

declare(strict_types=1);

namespace App\Infrastructure\Adapter\Out\Persistence\MySQL;

use App\Application\Port\Out\Batch\DispatchRecipientRepository;
use Illuminate\Database\Connection;

final readonly class MySqlDispatchRecipientRepository implements DispatchRecipientRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function recipientsOf(int $batchId): array
    {
        $rows = $this->connection->table('paquetes')
            ->where('id_lote', $batchId)
            ->whereNotNull('destinatario_correo')
            ->where('destinatario_correo', '<>', '')
            ->orderBy('orden_parada')
            ->orderBy('id')
            ->get(['destinatario_nombres', 'destinatario_correo', 'tracking_id']);

        $recipients = [];
        foreach ($rows as $row) {
            $recipients[] = [
                'nombres' => (string) $row->destinatario_nombres,
                'correo' => (string) $row->destinatario_correo,
                'tracking' => (string) $row->tracking_id,
            ];
        }

        return $recipients;
    }
}
