<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

use RuntimeException;

/** La API respondió con un error (en `error`) o no respondió. */
final class ErrorDeApi extends RuntimeException
{
}
