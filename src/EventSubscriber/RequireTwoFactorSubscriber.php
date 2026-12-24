<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Teacher;
use App\Security\TwoFactor\TwoFactorPolicy;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Lleva a configurar la verificación en dos pasos a quien está obligado a tenerla ({@see TwoFactorPolicy}) y aún no la tiene. */
final class RequireTwoFactorSubscriber implements EventSubscriberInterface
{
    private const array OPEN_ROUTES = [
        'app_profile_two_factor',
        'app_profile_two_factor_enable',
        ForcePasswordChangeSubscriber::ROUTE,
        'app_login',
        'app_logout',
    ];

    public function __construct(
        private readonly Security $security,
        private readonly TwoFactorPolicy $policy,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onKernelRequest', 5]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || \in_array($event->getRequest()->attributes->get('_route'), self::OPEN_ROUTES, true)) {
            return;
        }

        $user = $this->security->getUser();
        if ($user instanceof Teacher && !$user->isTotpAuthenticationEnabled() && $this->policy->isRequiredFor($user)
            && $this->security->isGranted('ROLE_TEACHER') && !$this->security->isGranted('IS_IMPERSONATOR')) {
            $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_profile_two_factor')));
        }
    }
}
