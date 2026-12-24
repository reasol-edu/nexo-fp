<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Uuid;

/**
 * Los identificadores de las rutas (`{id}`, `{centreId}`, `{positionId}`…) son UUID. Uno mal formado —un enlace
 * cortado al pegarlo, un rastreador— es una página que no existe (404): sin esta comprobación llegaría hasta la
 * base de datos, que no puede convertirlo, y acabaría en un error 500 y en el registro de errores.
 */
final class MalformedIdentifierSubscriber implements EventSubscriberInterface
{
    /** Rutas cuyo `{id}` no es un UUID (los mensajes fallidos se numeran, y su ruta ya exige cifras). */
    private const string EXCLUDED_PREFIX = 'app_admin_system_';

    public static function getSubscribedEvents(): array
    {
        // Después del cortafuegos (8), para que quien no ha entrado vaya a la pantalla de acceso, y antes del centro activo (4).
        return [KernelEvents::REQUEST => ['onKernelRequest', 5]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $attributes = $event->getRequest()->attributes;
        $route      = $attributes->get('_route');
        if (!$event->isMainRequest() || !\is_string($route) || !str_starts_with($route, 'app_') || str_starts_with($route, self::EXCLUDED_PREFIX)) {
            return;
        }

        foreach ((array) $attributes->get('_route_params', []) as $name => $value) {
            if (preg_match('/(?:^i|I)[dD]$/', (string) $name) === 1 && \is_string($value) && !$this->isConvertible($value)) {
                throw new NotFoundHttpException(\sprintf('Malformed identifier in route parameter "%s".', $name));
            }
        }
    }

    /** El mismo criterio que el tipo «uuid» de la base de datos, que admite más formas que Uuid::isValid(). */
    private function isConvertible(string $value): bool
    {
        try {
            Uuid::fromString($value);

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }
}
