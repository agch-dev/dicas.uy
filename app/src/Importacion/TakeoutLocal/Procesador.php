<?php

declare(strict_types=1);

namespace App\Importacion\TakeoutLocal;

use App\Images\ImageStore;
use App\Importacion\Takeout;
use Intervention\Image\ImageManager;
use RuntimeException;

/**
 * Procesa los originales del Takeout como los espera la API: cada foto en un WebP grande y una miniatura 3:4, con
 * la misma calidad que ImageStore y girada según su EXIF; cada Reel con ffmpeg a 720p, por debajo de Takeout::MAX_BYTES_REEL,
 * con un póster WebP de su primer cuadro.
 */
final class Procesador
{
    public const MINIATURA_ANCHO = 600;
    public const MINIATURA_ALTO = 800;
    /** El lado menor de un Reel. */
    public const REEL_LADO = 720;
    private const AUDIO_KBPS = 96;
    /** Por debajo de esto el Reel se ve mal: se saltea sin intentarlo. */
    private const MIN_VIDEO_KBPS = 250;

    private ImageManager $imagenes;

    /** @param string $temporal donde quedan los MP4 comprimidos y los intermedios */
    public function __construct(private string $temporal, private int $maxBytesReel = Takeout::MAX_BYTES_REEL)
    {
        $this->imagenes = ImageManager::gd();
        if (!is_dir($temporal)) {
            mkdir($temporal, 0755, true);
        }
    }

    /**
     * @return array{grande: string, miniatura: string} la ruta de cada WebP, en la carpeta temporal
     * @throws \Intervention\Image\Exceptions\DecoderException si no es una imagen
     */
    public function foto(string $ruta): array
    {
        $original = $this->legible($ruta);
        // Intervention gira la foto según su EXIF (hace falta la extensión exif)
        $imagen = $this->imagenes->read($original);
        $base = "{$this->temporal}/" . bin2hex(random_bytes(8));
        (clone $imagen)->scaleDown(ImageStore::LARGE_SIZE, ImageStore::LARGE_SIZE)
            ->toWebp(quality: ImageStore::LARGE_QUALITY)->save("{$base}.webp");
        $imagen->cover(self::MINIATURA_ANCHO, self::MINIATURA_ALTO)
            ->toWebp(quality: ImageStore::THUMB_QUALITY)->save("{$base}-thumb.webp");
        if ($original !== $ruta) {
            unlink($original);
        }

        return array_combine(TipoDeMedio::Foto->campos(), ["{$base}.webp", "{$base}-thumb.webp"]);
    }

    /**
     * El Reel comprimido, o null si no entra en el límite (se avisa y se saltea).
     *
     * @return ?array{mp4: string, poster: string} la ruta del MP4 y la del póster, en la carpeta temporal
     * @throws RuntimeException si ffmpeg falla
     */
    public function reel(string $ruta): ?array
    {
        $segundos = (float) trim(self::correr(['ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', $ruta]));
        // El bitrate de video para que entre, con un margen para el contenedor
        $videoKbps = (int) floor(($this->maxBytesReel * 8 * 0.95) / 1000 / max($segundos, 1) - self::AUDIO_KBPS);
        if ($videoKbps < self::MIN_VIDEO_KBPS) {
            return null;
        }

        $base = "{$this->temporal}/" . bin2hex(random_bytes(8));
        $lado = self::REEL_LADO;
        // El lado menor a 720 (sin agrandar), ya girado según la rotación del video
        $escala = "scale='if(gt(iw,ih),-2,min({$lado},iw))':'if(gt(iw,ih),min({$lado},ih),-2)'";
        self::correr([
            'ffmpeg', '-v', 'error', '-y', '-i', $ruta, '-map', '0:v:0', '-map', '0:a:0?',
            '-vf', $escala, '-c:v', 'libx264', '-preset', 'medium', '-crf', '23',
            '-maxrate', "{$videoKbps}k", '-bufsize', "{$videoKbps}k", '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', self::AUDIO_KBPS . 'k', '-movflags', '+faststart', "{$base}.mp4",
        ]);
        if (filesize("{$base}.mp4") > $this->maxBytesReel) {
            unlink("{$base}.mp4");

            return null;
        }

        self::correr(['ffmpeg', '-v', 'error', '-y', '-i', "{$base}.mp4", '-frames:v', '1', "{$base}-poster.png"]);
        $this->imagenes->read("{$base}-poster.png")->toWebp(quality: ImageStore::LARGE_QUALITY)->save("{$base}-poster.webp");
        unlink("{$base}-poster.png");

        return array_combine(TipoDeMedio::Reel->campos(), ["{$base}.mp4", "{$base}-poster.webp"]);
    }

    /** La ruta de una versión que GD puede leer: las HEIC (iPhone) se pasan antes a JPG con sips (macOS) o ffmpeg. */
    private function legible(string $ruta): string
    {
        if (!in_array(strtolower(pathinfo($ruta, PATHINFO_EXTENSION)), ['heic', 'heif'], true)) {
            return $ruta;
        }

        $jpg = "{$this->temporal}/" . bin2hex(random_bytes(8)) . '.jpg';
        $comando = trim((string) shell_exec('command -v sips')) !== ''
            ? ['sips', '-s', 'format', 'jpeg', $ruta, '--out', $jpg]
            : ['ffmpeg', '-v', 'error', '-y', '-i', $ruta, '-frames:v', '1', $jpg];
        self::correr($comando);

        return $jpg;
    }

    /**
     * @param list<string> $comando
     * @return string lo que imprimió
     * @throws RuntimeException si termina con error
     */
    private static function correr(array $comando): string
    {
        $proceso = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        if ($proceso === false) {
            throw new RuntimeException("No se pudo correr {$comando[0]}.");
        }
        $salida = (string) stream_get_contents($tuberias[1]);
        $errores = (string) stream_get_contents($tuberias[2]);
        if (proc_close($proceso) !== 0) {
            throw new RuntimeException("{$comando[0]} falló: " . trim($errores));
        }

        return $salida;
    }
}
