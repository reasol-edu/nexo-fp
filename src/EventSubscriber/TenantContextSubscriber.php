<?php

namespace App\EventSubscriber;

use App\Entity\Teacher;
use App\Repository\EducationalCentreRepository;
use App\Service\TenantContext;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', priority: 4)]
final class TenantContextSubscriber
{
    private const EXCLUDED_ROUTES = [
        'app_login',
        'app_logout',
        ForcePasswordChangeSubscriber::ROUTE,   // si no, las dos redirecciones se perseguirían sin fin
        'app_select_centre',
        'app_select_centre_choose',
        'app_profile',
        'app_profile_settings',
        'app_profile_two_factor',
        'app_profile_two_factor_enable',
        'app_profile_two_factor_codes',
        'app_profile_two_factor_disable',
        'app_profile_verify_email',
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EducationalCentreRepository $centres,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $route = $event->getRequest()->attributes->get('_route');

        if (\in_array($route, self::EXCLUDED_ROUTES, strict: true)) {
            return;
        }

        // Admin section does not require centre selection
        if (\is_string($route) && \str_starts_with($route, 'app_admin')) {
            return;
        }

        $user = $this->security->getUser();
        // Sin ROLE_TEACHER falta aún el código de la verificación en dos pasos.
        if (!$user instanceof Teacher || !$this->security->isGranted('ROLE_TEACHER')) {
            return;
        }

        if ($this->tenantContext->isSelected()) {
            // Guard against stale sessions where the stored UUID no longer resolves
            if ($this->tenantContext->getSelectedCentre() === null) {
                $this->tenantContext->clear();
            } else {
                return;
            }
        }

        $centres = $this->centres->findAccessibleByTeacher($user);

        if (\count($centres) === 1) {
            $this->tenantContext->selectCentre($centres[0]);
            return;
        }

        $event->setResponse(new RedirectResponse(
            $this->urlGenerator->generate('app_select_centre')
        ));
    }
}
