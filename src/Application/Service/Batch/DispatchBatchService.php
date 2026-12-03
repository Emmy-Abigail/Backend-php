<?php

declare(strict_types=1);

namespace App\Application\Service\Batch;

use App\Application\Exception\BatchVersionMismatch;
use App\Application\Exception\DispatchSnapshotChanged;
use App\Application\Exception\RouteUnavailable;
use App\Application\Exception\UserNotAllowed;
use App\Application\Port\In\Batch\DispatchBatchCommand;
use App\Application\Port\In\Batch\DispatchBatchResult;
use App\Application\Port\In\Batch\DispatchBatchUseCase;
use App\Application\Port\Out\Batch\BatchDispatchRepository;
use App\Application\Port\Out\Batch\DispatchRecipientRepository;
use App\Application\Port\Out\Batch\DispatchSnapshot;
use App\Application\Port\Out\Notification\DispatchNoticeMailer;
use App\Application\Port\Out\Route\RouteOptimizerGateway;
use App\Application\Port\Out\Route\RouteStop;
use Throwable;

final readonly class DispatchBatchService implements DispatchBatchUseCase
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private BatchDispatchRepository $repository,
        private RouteOptimizerGateway $routes,
        private ?DispatchRecipientRepository $recipients = null,
        private ?DispatchNoticeMailer $mailer = null,
    ) {
    }

    public function execute(DispatchBatchCommand $command): DispatchBatchResult
    {
        $operator = $command->operator;

        if ($operator->role !== 'OPERADOR' || $operator->idSede === null || $operator->mustChangePassword) {
            throw new UserNotAllowed('Solo un operador habilitado con sede puede despachar lotes');
        }

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $snapshot = $this->repository->snapshot($command->batchId, $operator->idSede);

            if ($snapshot->version !== $command->version) {
                throw new BatchVersionMismatch('El lote cambió; recárgalo e inténtalo de nuevo');
            }

            // Python se consulta antes de la transacción: una llamada lenta no debe
            // mantener bloqueados el lote, sus paquetes ni el conductor.
            [$order, $optimized] = $this->routeOrder($snapshot);

            try {
                $result = $this->repository->dispatch($command, $snapshot, $order);
                // El despacho ya quedo guardado: recien ahora se avisa a los destinatarios.
                $this->notifyRecipients($result->batchId, $result->code);

                return $optimized ? $result : $result->withoutOptimizedRoute();
            } catch (DispatchSnapshotChanged) {
                // Entró un paquete o hubo un bloqueo mientras se calculaba la ruta:
                // se vuelve a leer el lote para que el orden incluya todos sus paquetes.
            }
        }

        throw new DispatchSnapshotChanged('El lote cambió durante el despacho; inténtalo de nuevo');
    }

    /**
     * Epica 4: al despachar, cada destinatario con correo recibe su codigo de seguimiento.
     * Un fallo del correo nunca revierte ni bloquea el despacho.
     */
    private function notifyRecipients(int $batchId, string $batchCode): void
    {
        if ($this->recipients === null || $this->mailer === null) {
            return;
        }

        try {
            $recipients = $this->recipients->recipientsOf($batchId);
            if ($recipients === []) {
                return;
            }
            $sent = $this->mailer->sendDispatchNotices($recipients);
            // Sin datos personales en el log: solo el lote y los totales.
            error_log(sprintf('Aviso de despacho del lote %s: %d de %d correos enviados', $batchCode, $sent, count($recipients)));
        } catch (Throwable) {
            error_log(sprintf('No se pudieron enviar los avisos de despacho del lote %s', $batchCode));
        }
    }

    /**
     * Respaldo (enunciado, pág. 6): si Python no responde (el gateway ya reintenta una vez),
     * el lote se despacha igual con las paradas en orden de registro para no bloquear la operación.
     *
     * @return array{0: list<int>, 1: bool}
     */
    private function routeOrder(DispatchSnapshot $snapshot): array
    {
        try {
            return [$this->routes->order($snapshot->sedeId, $snapshot->stops), true];
        } catch (RouteUnavailable) {
            return [array_map(static fn (RouteStop $stop): int => $stop->packageId, $snapshot->stops), false];
        }
    }
}
