<?php

declare(strict_types=1);

namespace App\Images;

/** Una imagen con más de ImageStore::MAX_PIXELS: no se decodifica. */
final class ImagenDemasiadoGrande extends \InvalidArgumentException
{
}
