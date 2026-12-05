<?php

declare(strict_types=1);

namespace App\Application\Exception;

use DomainException;

/** El conductor todavía tiene lotes asignados o en ruta: no se puede inhabilitar. */
final class DriverHasPendingBatches extends DomainException
{
}
