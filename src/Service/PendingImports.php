<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Ficheros subidos a una importación a la espera de que se confirme su vista previa.
 *
 * El fichero se guarda tal cual y se vuelve a leer al confirmar: lo que se aplica nunca depende de datos
 * reenviados por el formulario, solo de qué filas se marcan. Cada sesión puede tener uno por tipo de
 * importación, y solo ella puede recuperarlo. Llevan datos personales, así que solo los puede leer el usuario
 * del servidor y los que se quedan sin confirmar se borran al día siguiente, en la primera subida que haya.
 */
final class PendingImports
{
    public const string STUDENTS    = 'student';
    public const string TEACHERS    = 'teacher';
    public const string ASSIGNMENTS = 'assignments';
    public const string COMPANIES   = 'company';

    private const int MAX_AGE_SECONDS = 86400;

    public function __construct(
        private readonly RequestStack $requestStack,
        #[Autowire('%kernel.project_dir%/var/tmp')]
        private readonly string $dir,
    ) {}

    /** Guarda el fichero y devuelve el id que la vista previa reenvía al confirmar. */
    public function save(string $kind, string $content): string
    {
        $this->purge($kind);

        $directory = $this->directory($kind);
        if (!is_dir($directory) && !mkdir($directory, 0o700, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('No se pudo crear la carpeta de importaciones "%s".', $directory));
        }

        $id   = Uuid::v4()->toRfc4122();
        $path = $directory . '/' . $id;
        touch($path);
        chmod($path, 0o600);
        file_put_contents($path, $content);

        $this->forget($kind);
        $this->requestStack->getSession()->set($this->sessionKey($kind), $id);

        return $id;
    }

    /** Ruta del fichero con ese id, o null si no es el que esta sesión tiene pendiente o ya no existe. */
    public function path(string $kind, string $id): ?string
    {
        if ($id === '' || $id !== $this->requestStack->getSession()->get($this->sessionKey($kind))) {
            return null;
        }

        $path = $this->directory($kind) . '/' . $id;

        return is_file($path) ? $path : null;
    }

    /** Contenido del fichero, que deja de estar pendiente: una vista previa solo se confirma una vez. */
    public function consume(string $kind, string $id): ?string
    {
        $path = $this->path($kind, $id);
        if ($path === null) {
            return null;
        }

        $content = (string) file_get_contents($path);
        $this->forget($kind);

        return $content;
    }

    /** Descarta el fichero que esta sesión tuviera pendiente. */
    public function forget(string $kind): void
    {
        try {
            $id = $this->requestStack->getSession()->remove($this->sessionKey($kind));
        } catch (SessionNotFoundException) {
            return;
        }

        if (\is_string($id) && Uuid::isValid($id)) {
            @unlink($this->directory($kind) . '/' . $id);
        }
    }

    /** Borra las vistas previas que nadie confirmó. */
    private function purge(string $kind): void
    {
        foreach (glob($this->directory($kind) . '/*') ?: [] as $path) {
            if (is_file($path) && time() - (int) filemtime($path) > self::MAX_AGE_SECONDS) {
                @unlink($path);
            }
        }
    }

    /** Las mismas carpetas que usaban las versiones anteriores, para que la limpieza alcance también lo que dejaron. */
    private function directory(string $kind): string
    {
        return $this->dir . '/' . ($kind === self::ASSIGNMENTS ? 'assignment' : $kind) . '-imports';
    }

    private function sessionKey(string $kind): string
    {
        return $kind . '_import_id';
    }
}
