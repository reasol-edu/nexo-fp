<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Cabeceras que impiden incrustar la aplicación en la página de otro sitio (clickjacking) y que un `<base>`
 * inyectado redirija sus enlaces y formularios. Van aquí y no en el servidor web para que protejan también las
 * instalaciones cuya configuración (Caddyfile, Apache, nginx) no se actualiza con la aplicación.
 *
 * Es solo la parte de la Content-Security-Policy que no afecta a scripts ni estilos; el resto sigue pendiente
 * (ver skills/security-notes.md).
 */
final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onKernelResponse'];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        if (!$headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'");
        }
    }
}
