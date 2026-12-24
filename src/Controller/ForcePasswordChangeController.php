<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Teacher;
use App\EventSubscriber\ForcePasswordChangeSubscriber;
use App\Service\PasswordPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/** La única pantalla disponible para quien está obligado a cambiar la contraseña ({@see ForcePasswordChangeSubscriber}). */
final class ForcePasswordChangeController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly TranslatorInterface $translator,
        private readonly PasswordPolicy $passwordPolicy,
    ) {}

    #[Route('/cambio-de-contrasena', name: ForcePasswordChangeSubscriber::ROUTE, methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        $teacher = $this->getUser();
        if (!$teacher instanceof Teacher || !$teacher->mustChangePassword()) {
            return $this->redirectToRoute('app_dashboard');
        }

        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('force_password_change', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $new    = $request->request->getString('new_password');
            $errors = $this->validate($teacher, $request->request->getString('current_password'), $new, $request->request->getString('new_password_confirm'));
            if ($errors === []) {
                $teacher->setPassword($this->hasher->hashPassword($teacher, $new))
                    ->setForcePasswordChange(false)
                    ->setPasswordResetToken(null)
                    ->setPasswordResetTokenExpiresAt(null);
                $this->em->flush();
                $this->addFlash('success', $this->t('force_password_change.flash.success'));

                return $this->redirectToRoute('app_dashboard');
            }
        }

        return $this->render('security/force_password_change.html.twig', ['errors' => $errors]);
    }

    /** @return array<string, string> mensajes de error por campo */
    private function validate(Teacher $teacher, string $current, string $new, string $confirm): array
    {
        $errors = [];

        if ($current === '') {
            $errors['current_password'] = $this->t('profile.error.current_password_required');
        } elseif (!$this->hasher->isPasswordValid($teacher, $current)) {
            $errors['current_password'] = $this->t('profile.error.current_password_invalid');
        }

        $violation = $this->passwordPolicy->firstViolationKey($new, $teacher->getUsername());
        if ($violation !== null) {
            $errors['new_password'] = $this->t($violation, ['%min%' => PasswordPolicy::MIN_LENGTH]);
        } elseif ($new === $current) {
            $errors['new_password'] = $this->t('force_password_change.error.same');
        }

        if ($new !== $confirm) {
            $errors['new_password_confirm'] = $this->t('profile.error.password_mismatch');
        }

        return $errors;
    }

    /** @param array<string, int> $parameters */
    private function t(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'messages');
    }
}
