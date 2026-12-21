<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Images\ImageStore;
use App\Images\ImagenDemasiadoGrande;
use Intervention\Image\Exceptions\DecoderException;
use Psr\Http\Message\UploadedFileInterface;

/** Una imagen de un formulario del admin que no se pudo guardar; el mensaje va junto a su campo. */
final class SubidaFallida extends \RuntimeException
{
    /**
     * La imagen que llegó, si llegó entera.
     *
     * @param string $imagen cómo se la nombra en el mensaje: «la imagen», «la foto»
     * @throws self
     */
    public static function recibida(mixed $subida, string $imagen = 'la imagen'): UploadedFileInterface
    {
        if (!$subida instanceof UploadedFileInterface || $subida->getError() !== UPLOAD_ERR_OK) {
            throw new self("No se pudo subir {$imagen}. Probá con una más liviana.");
        }

        return $subida;
    }

    /**
     * Corre `$procesar` (un guardado de ImageStore) y pasa lo que falle a un mensaje para mostrar.
     *
     * @template T
     * @param callable(): T $procesar
     * @return T
     * @throws self
     */
    public static function alProcesar(callable $procesar, string $imagen = 'la imagen'): mixed
    {
        try {
            return $procesar();
        } catch (SubidaFallida $e) {
            throw $e;
        } catch (ImagenDemasiadoGrande) {
            throw new self(ucfirst($imagen) . ' es demasiado grande (más de ' . ImageStore::MAX_PIXELS / 1_000_000 . ' megapíxeles).');
        } catch (DecoderException) {
            throw new self('No es una imagen.');
        } catch (\Exception) {
            throw new self("No se pudo procesar {$imagen}.");
        }
    }
}
