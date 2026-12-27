<?php

namespace App\Controller\Admin;

use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Repository\TeacherRepository;
use App\Service\ActivityLogService;
use App\Service\TeacherFormValidator;
use App\Service\TeacherReplacement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/docentes')]
#[IsGranted('ROLE_ADMIN')]
class TeacherController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TeacherRepository $teachers,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly TranslatorInterface $translator,
        private readonly TeacherFormValidator $validator,
        private readonly ActivityLogService $activityLog,
        private readonly TeacherReplacement $replacement,
    ) {}

    #[Route('', name: 'app_admin_teachers_index')]
    public function index(): Response
    {
        return $this->render('admin/teacher/index.html.twig');
    }

    #[Route('/nuevo', name: 'app_admin_teachers_new')]
    public function new(Request $request): Response
    {
        $errors = [];
        $values = ['first_name' => '', 'last_name' => '', 'username' => '', 'email' => '', 'password' => ''];
        $flags  = ['admin' => false, 'active' => true, 'external' => false, 'force_password_change' => true];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('new_teacher', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $values = [
                'first_name' => trim($request->request->getString('first_name')),
                'last_name'  => trim($request->request->getString('last_name')),
                'username'   => trim($request->request->getString('username')),
                'email'      => trim($request->request->getString('email')),
                'password'   => $request->request->getString('password'),
            ];
            $flags = [
                'admin'    => $request->request->has('admin'),
                'active'   => $request->request->has('active'),
                'external' => $request->request->getString('auth_method') === 'external',
                'force_password_change' => $request->request->getBoolean('force_password_change', true),
            ];

            $errors = $this->validator->validate($values, !$flags['external']);

            if (empty($errors['username']) && $this->teachers->findByUsername($values['username']) !== null) {
                $errors['username'] = $this->t('teacher.error.username_duplicate');
            }

            if (empty($errors)) {
                $teacher = new Teacher(new PersonName($values['first_name'], $values['last_name']));
                $teacher->setUsername($values['username'])
                    ->setEmail($values['email'] !== '' ? $values['email'] : null)
                    ->setAdmin($flags['admin'])
                    ->setActive($flags['active'])
                    ->setExternal($flags['external'])
                    ->setForcePasswordChange(!$flags['external'] && $flags['force_password_change']);

                if (!$flags['external']) {
                    $teacher->setPassword($this->hasher->hashPassword($teacher, $values['password']));
                }

                $this->em->persist($teacher);
                $this->em->flush();

                $this->addFlash('success', $this->t('teacher.flash.created'));

                return $this->redirectToRoute('app_admin_teachers_index');
            }
        }

        return $this->render('admin/teacher/new.html.twig', [
            'errors' => $errors,
            'values' => $values,
            'flags'  => $flags,
        ]);
    }

    #[Route('/{id}', name: 'app_admin_teachers_edit')]
    public function edit(string $id, Request $request): Response
    {
        $teacher = $this->teachers->findById($id);
        if ($teacher === null) {
            throw $this->createNotFoundException();
        }

        $currentUser = $this->getUser();
        $isCurrentUser = $currentUser instanceof Teacher && $currentUser->getId()->toRfc4122() === $id;

        $errors = [];
        $values = [
            'first_name' => $teacher->getName()->getFirstName(),
            'last_name'  => $teacher->getName()->getLastName(),
            'username'   => $teacher->getUsername(),
            'email'      => $teacher->getEmail() ?? '',
            'password'   => '',
        ];
        $flags = [
            'admin'    => $teacher->isAdmin(),
            'active'   => $teacher->isActive(),
            'external' => $teacher->isExternal(),
            'force_password_change' => $teacher->mustChangePassword(),
        ];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('edit_teacher_' . $id, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $values = [
                'first_name' => trim($request->request->getString('first_name')),
                'last_name'  => trim($request->request->getString('last_name')),
                'username'   => trim($request->request->getString('username')),
                'email'      => trim($request->request->getString('email')),
                'password'   => $request->request->getString('password'),
            ];
            $flags = [
                'admin'    => $request->request->has('admin'),
                'active'   => $request->request->has('active'),
                'external' => $request->request->getString('auth_method') === 'external',
                'force_password_change' => $request->request->getBoolean('force_password_change', $teacher->mustChangePassword()),
            ];

            // Las casillas «administrador» y «activo» se muestran desactivadas en la propia cuenta, y el
            // navegador no envía los campos desactivados: no significa que se quiera quitar el permiso o
            // desactivar la cuenta. Se ignora lo recibido y se conserva el valor actual (un envío
            // manipulado tampoco puede quitarse el permiso ni desactivarse a sí mismo).
            if ($isCurrentUser) {
                $flags['admin']  = $teacher->isAdmin();
                $flags['active'] = $teacher->isActive();
            }

            $errors = $this->validator->validate($values, false);

            $existing = $this->teachers->findByUsername($values['username']);
            if (empty($errors['username']) && $existing !== null
                && $existing->getId()->toRfc4122() !== $id) {
                $errors['username'] = $this->t('teacher.error.username_duplicate');
            }

            if (empty($errors)) {
                $teacher->setName(new PersonName($values['first_name'], $values['last_name']))
                    ->setUsername($values['username'])
                    ->setEmail($values['email'] !== '' ? $values['email'] : null)
                    ->setAdmin($flags['admin'])
                    ->setActive($flags['active'])
                    ->setExternal($flags['external'])
                    ->setForcePasswordChange(!$flags['external'] && $flags['force_password_change']);

                if ($values['password'] !== '') {
                    $teacher->setPassword($this->hasher->hashPassword($teacher, $values['password']));
                }

                $this->em->flush();

                $this->addFlash('success', $this->t('teacher.flash.saved'));

                return $this->redirectToRoute('app_admin_teachers_edit', ['id' => $id]);
            }
        }

        return $this->render('admin/teacher/edit.html.twig', [
            'teacher'         => $teacher,
            'errors'          => $errors,
            'values'          => $values,
            'flags'           => $flags,
            'is_current_user' => $isCurrentUser,
        ]);
    }

    /** Para quien ha perdido el móvil y los códigos de recuperación: vuelve a entrar solo con su contraseña. */
    #[Route('/{id}/restablecer-verificacion', name: 'app_admin_teachers_reset_two_factor', methods: ['POST'])]
    public function resetTwoFactor(string $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('reset_two_factor_' . $id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $teacher = $this->teachers->findById($id);
        if ($teacher === null) {
            throw $this->createNotFoundException();
        }

        $teacher->disableTotp();
        $this->em->flush();
        $this->activityLog->log('two_factor.reset', ['entityId' => $id, 'username' => $teacher->getUsername()]);
        $this->addFlash('success', $this->t('teacher.two_factor.flash_reset'));

        return $this->redirectToRoute('app_admin_teachers_edit', ['id' => $id]);
    }

    #[Route('/{id}/eliminar', name: 'app_admin_teachers_delete', methods: ['POST'])]
    public function delete(string $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('delete_teacher_' . $id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $teacher = $this->teachers->findById($id);
        if ($teacher === null) {
            throw $this->createNotFoundException();
        }

        $currentUser = $this->getUser();
        if ($currentUser instanceof Teacher && $currentUser->getId()->toRfc4122() === $id) {
            $this->addFlash('error', $this->t('teacher.flash.delete_self_error'));

            return $this->redirectToRoute('app_admin_teachers_index');
        }

        try {
            // Junto con el borrado: si no se puede eliminar, sus sustituciones siguen como estaban.
            $this->replacement->atomically(function () use ($teacher): void {
                $this->replacement->endForLeaver($teacher);
                $this->em->remove($teacher);
            });
            $this->addFlash('success', $this->t('teacher.flash.deleted'));
        } catch (\Exception) {
            $this->addFlash('error', $this->t('teacher.flash.delete_error'));
        }

        return $this->redirectToRoute('app_admin_teachers_index');
    }

    private function t(string $key): string
    {
        return $this->translator->trans($key, [], 'admin');
    }
}
