<?php

declare(strict_types=1);

namespace App\Application\Port\Out\Notification;

/** Aviso por correo al destinatario cuando su paquete se despacha (Épica 4: notificaciones de tracking). */
interface DispatchNoticeMailer
{
    /**
     * Envía todos los avisos del lote en una sola conexión SMTP.
     *
     * @param list<array{nombres: string, correo: string, tracking: string}> $recipients
     * @return int cuántos correos se enviaron
     */
    public function sendDispatchNotices(array $recipients): int;
}
