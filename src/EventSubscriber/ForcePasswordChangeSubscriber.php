<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Teacher;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Quien está obligado a cambiar la contraseña no puede usar nada más hasta que lo haga. No afecta a un administrador
 * que actúa como otra persona: no conoce su contraseña ni debe elegirla por ella.
 */
final class ForcePasswordChangeSubscriber implements EventSubscriberInterface
{
    public const string ROUTE = 'app_force_password_change';

    private const array OPEN_ROUTES = [self::ROUTE, 'app_login', 'app_logout'];

    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public static function getSubscribedEvents(): array
    {
        // Tras el cierre por inactividad (6) y antes de que TenantContextSubscriber (4) pida elegir un centro.
        return [KernelEvents::REQUEST => ['onKernelRequest', 5]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || \in_array($event->getRequest()->attributes->get('_route'), self::OPEN_ROUTES, true)) {
            return;
        }

        $user = $this->security->getUser();
        // Sin ROLE_TEACHER falta aún el código de la verificación en dos pasos, que va primero.
        if ($user instanceof Teacher && $user->mustChangePassword()
            && $this->security->isGranted('ROLE_TEACHER') && !$this->security->isGranted('IS_IMPERSONATOR')) {
            $event->setResponse(new RedirectResponse($this->urlGenerator->generate(self::ROUTE)));
        }
    }
}
