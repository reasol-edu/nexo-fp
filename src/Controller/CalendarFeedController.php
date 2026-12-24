<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CalendarFeed;
use App\Entity\EducationalCentre;
use App\Entity\Teacher;
use App\Repository\CalendarFeedRepository;
use App\Repository\EducationalCentreRepository;
use App\Service\CalendarFeedBuilder;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** El calendario de estancias para Google Calendar, Apple Calendar, Outlook o el móvil ({@see CalendarFeed}). */
final class CalendarFeedController extends AbstractController
{
    private const string SESSION_TOKEN = 'calendar_feed_token';

    public function __construct(
        private readonly CalendarFeedRepository $feeds,
        private readonly EntityManagerInterface $em,
        private readonly TenantContext $tenantContext,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Route('/calendario/suscripcion', name: 'app_calendar_subscription', methods: ['GET'])]
    public function subscription(Request $request): Response
    {
        [$teacher, $centre] = $this->context();

        // Recién generada: se enseña una vez, porque solo se guarda su hash.
        $token = $request->getSession()->remove(self::SESSION_TOKEN);
        $url   = \is_string($token) ? $this->generateUrl('app_calendar_feed', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL) : null;

        return $this->render('calendar/subscription.html.twig', [
            'centre'     => $centre,
            'feed'       => $this->feeds->findFor($teacher, $centre),
            'url'        => $url,
            'webcal_url' => $url !== null ? preg_replace('#^https?://#', 'webcal://', $url) : null,
        ]);
    }

    /** Crea la dirección o la sustituye por otra: la anterior deja de funcionar. */
    #[Route('/calendario/suscripcion/generar', name: 'app_calendar_subscription_generate', methods: ['POST'])]
    public function generate(Request $request, ClockInterface $clock): Response
    {
        $this->requireOwnRequest($request);
        [$teacher, $centre] = $this->context();

        $feed  = $this->feeds->findFor($teacher, $centre) ?? new CalendarFeed($teacher, $centre);
        $token = $feed->renewToken($clock->now());
        $this->em->persist($feed);
        $this->em->flush();
        $request->getSession()->set(self::SESSION_TOKEN, $token);

        return $this->redirectToRoute('app_calendar_subscription');
    }

    #[Route('/calendario/suscripcion/desactivar', name: 'app_calendar_subscription_disable', methods: ['POST'])]
    public function disable(Request $request): Response
    {
        $this->requireOwnRequest($request);
        $feed = $this->feeds->findFor(...$this->context());
        if ($feed !== null) {
            $this->em->remove($feed);
            $this->em->flush();
        }
        $this->addFlash('success', $this->translator->trans('feed.flash.disabled', [], 'calendar'));

        return $this->redirectToRoute('app_calendar_subscription');
    }

    /** Público. Deja de responder si la cuenta se desactiva o pierde el acceso al centro. */
    #[Route('/calendario/suscripcion/{token}.ics', name: 'app_calendar_feed', requirements: ['token' => '[0-9a-f]{48}'], methods: ['GET'])]
    public function feed(string $token, CalendarFeedBuilder $builder, EducationalCentreRepository $centres): Response
    {
        $feed = $this->feeds->findByToken($token);
        if ($feed === null || !$feed->getTeacher()->isActive()
            || !\in_array($feed->getEducationalCentre(), $centres->findAccessibleByTeacher($feed->getTeacher()), true)) {
            throw $this->createNotFoundException();
        }

        return new Response($builder->build($feed->getTeacher(), $feed->getEducationalCentre()), Response::HTTP_OK, [
            'Content-Type'        => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="estancias.ics"',
            'Cache-Control'       => 'private, no-store',
            'X-Robots-Tag'        => 'noindex',
        ]);
    }

    /** @return array{Teacher, EducationalCentre} */
    private function context(): array
    {
        $teacher = $this->getUser();
        $centre  = $this->tenantContext->getSelectedCentre();
        if (!$teacher instanceof Teacher || $centre === null) {
            throw $this->createAccessDeniedException();
        }

        return [$teacher, $centre];
    }

    /** Un administrador que actúa como otra persona no puede llevarse una dirección que seguiría sirviéndole después. */
    private function requireOwnRequest(Request $request): void
    {
        if (!$this->isCsrfTokenValid('calendar_feed', $request->request->getString('_token')) || $this->isGranted('IS_IMPERSONATOR')) {
            throw $this->createAccessDeniedException();
        }
    }
}
