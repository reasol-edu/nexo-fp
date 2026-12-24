<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Security\ContentSecurityPolicy;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Cabeceras que impiden incrustar la aplicación en la página de otro sitio (clickjacking) y que un `<base>`
 * inyectado redirija sus enlaces y formularios. Van aquí y no en el servidor web para que protejan también las
 * instalaciones cuya configuración (Caddyfile, Apache, nginx) no se actualiza con la aplicación.
 *
 * Esa es la parte obligatoria de la Content-Security-Policy. La política completa ({@see ContentSecurityPolicy}), que
 * limita también scripts y estilos, se envía de momento solo en observación (ver skills/security-notes.md).
 */
final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ContentSecurityPolicy $policy,
    ) {}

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

        // Solo en las páginas: ni en los ficheros ni en los fragmentos con los que se actualizan los Live Components.
        $accept = (string) $event->getRequest()->headers->get('Accept');
        if (str_starts_with((string) $headers->get('Content-Type', 'text/html'), 'text/html') && !str_contains($accept, 'live-component')) {
            $headers->set('Content-Security-Policy-Report-Only', $this->policy->header());
        }
    }
}
