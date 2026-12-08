<?php

declare(strict_types=1);

namespace App\Importacion;

use DomainException;

/** La Importación no existe o ya no está pendiente (se aplicó, se descartó o venció). */
final class ImportacionNoPendiente extends DomainException
{
}
