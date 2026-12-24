<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Teacher;
use App\Security\TwoFactor\TwoFactorEnrolment;
use App\Security\TwoFactor\TwoFactorPolicy;
use App\Service\ActivityLogService;
use App\Service\SenecaAuthenticatorService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * «Mi perfil → Verificación en dos pasos». Una sesión que alguien dejó abierta no basta para nada de esto: activarla pide la
 * contraseña; quitarla o renovar los códigos de recuperación, un código actual.
 */
#[Route('/perfil/verificacion-en-dos-pasos')]
#[IsGranted('ROLE_TEACHER')]
final class TwoFactorController extends AbstractController
{
    private const string PENDING_SECRET = 'two_factor.pending_secret';

    public function __construct(
        private readonly TwoFactorPolicy $policy,
        private readonly TwoFactorEnrolment $enrolment,
        private readonly EntityManagerInterface $em,
        private readonly ActivityLogService $activityLog,
        private readonly TranslatorInterface $translator,
        #[Target('two_factor.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly SenecaAuthenticatorService $seneca,
    ) {}

    #[Route('', name: 'app_profile_two_factor', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->page($request, $this->teacher());
    }

    #[Route('/activar', name: 'app_profile_two_factor_enable', methods: ['POST'])]
    public function enable(Request $request): Response
    {
        $teacher = $this->teacher();
        $this->checkToken($request, 'two_factor_enable');

        $secret = $request->getSession()->get(self::PENDING_SECRET);
        if ($teacher->isTotpAuthenticationEnabled() || !\is_string($secret) || !$this->policy->isAvailable()) {
            return $this->redirectToRoute('app_profile_two_factor');
        }
        if (!$this->attemptAllowed($teacher)) {
            return $this->page($request, $teacher, error: 'two_factor.error.too_many');
        }
        if (!$this->isPasswordValid($teacher, $request->request->getString('password'))) {
            return $this->page($request, $teacher, error: 'two_factor.error.password');
        }
        if (!$this->enrolment->verifyNew($secret, $request->request->getString('code'))) {
            return $this->page($request, $teacher, error: 'two_factor.error.code');
        }

        $codes = $this->enrolment->enable($teacher, $secret);
        $this->em->flush();
        $request->getSession()->remove(self::PENDING_SECRET);
        $this->activityLog->log('two_factor.enabled');

        return $this->page($request, $teacher, codes: $codes);
    }

    #[Route('/codigos', name: 'app_profile_two_factor_codes', methods: ['POST'])]
    public function renewCodes(Request $request): Response
    {
        $teacher = $this->teacher();
        $this->checkToken($request, 'two_factor_codes');
        if (!$teacher->isTotpAuthenticationEnabled()) {
            return $this->redirectToRoute('app_profile_two_factor');
        }
        if (($error = $this->currentCodeError($request, $teacher)) !== null) {
            return $this->page($request, $teacher, error: $error);
        }

        $codes = $this->enrolment->renewBackupCodes($teacher);
        $this->em->flush();
        $this->activityLog->log('two_factor.codes_renewed');

        return $this->page($request, $teacher, codes: $codes);
    }

    #[Route('/desactivar', name: 'app_profile_two_factor_disable', methods: ['POST'])]
    public function disable(Request $request): Response
    {
        $teacher = $this->teacher();
        $this->checkToken($request, 'two_factor_disable');
        if (!$teacher->isTotpAuthenticationEnabled() || $this->policy->isRequiredFor($teacher)) {
            return $this->redirectToRoute('app_profile_two_factor');
        }
        if (($error = $this->currentCodeError($request, $teacher)) !== null) {
            return $this->page($request, $teacher, error: $error);
        }

        $teacher->disableTotp();
        $this->em->flush();
        $this->activityLog->log('two_factor.disabled');
        $this->addFlash('success', $this->translator->trans('two_factor.flash.disabled', [], 'messages'));

        return $this->redirectToRoute('app_profile_two_factor');
    }

    /** @param list<string>|null $codes códigos de recuperación recién generados: solo se ven esta vez */
    private function page(Request $request, Teacher $teacher, ?string $error = null, ?array $codes = null): Response
    {
        $setup = null;
        if (!$teacher->isTotpAuthenticationEnabled() && $this->policy->isAvailable()) {
            // Hasta que se confirma, el secreto vive en la sesión: al recargar se ve el mismo QR.
            $secret = $request->getSession()->get(self::PENDING_SECRET);
            if (!\is_string($secret)) {
                $secret = $this->enrolment->newSecret();
                $request->getSession()->set(self::PENDING_SECRET, $secret);
            }
            $setup = ['qr' => $this->enrolment->qrCode($teacher, $secret), 'secret' => trim(chunk_split($secret, 4, ' '))];
        }

        $response = $this->render('profile/two_factor.html.twig', [
            'teacher'   => $teacher,
            'available' => $this->policy->isAvailable(),
            'required'  => $this->policy->isRequiredFor($teacher),
            'setup'     => $setup,
            'codes'     => $codes,
            'error'     => $error,
        ], new Response(status: $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
        // Lleva el secreto o los códigos: que no quede en ninguna caché.
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function currentCodeError(Request $request, Teacher $teacher): ?string
    {
        if (!$this->attemptAllowed($teacher)) {
            return 'two_factor.error.too_many';
        }

        return $this->enrolment->verifyCurrent($teacher, $request->request->getString('code')) ? null : 'two_factor.error.code';
    }

    /** El mismo límite que al iniciar sesión (TwoFactorAttemptLimiter). */
    private function attemptAllowed(Teacher $teacher): bool
    {
        return $this->limiter->create($teacher->getUserIdentifier())->consume()->isAccepted();
    }

    /** La contraseña de la cuenta o, si entra con Séneca, la de Séneca. */
    private function isPasswordValid(Teacher $teacher, string $password): bool
    {
        if ($password === '') {
            return false;
        }
        if ($teacher->isExternal()) {
            try {
                return $this->seneca->isEnabled() && $this->seneca->checkUserCredentials($teacher->getUsername(), $password);
            } catch (\Throwable) {
                return false;
            }
        }

        return $this->hasher->isPasswordValid($teacher, $password);
    }

    private function teacher(): Teacher
    {
        $teacher = $this->getUser();
        if (!$teacher instanceof Teacher || $this->isGranted('IS_IMPERSONATOR')) {
            // Quien ha entrado con «Acceder como» no puede atar la cuenta de otra persona a su propio móvil.
            throw $this->createAccessDeniedException();
        }

        return $teacher;
    }

    private function checkToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
