<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\Group;
use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Repository\EducationalCentreRepository;
use App\Repository\GroupRepository;
use App\Repository\TeacherRepository;
use App\Repository\TeacherSubstitutionRepository;
use App\Service\CentreTeacherImporter;
use App\Service\CsvTemplateResponse;
use App\Service\GroupAssignmentImporter;
use App\Service\PendingImports;
use App\Service\TeacherFormValidator;
use App\Service\TeacherImportRow;
use App\Service\TeacherReplacement;
use App\Service\TeacherReplacementException;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use App\Security\Voter\EducationalCentreVoter;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/centros/{centreId}/docentes-curso')]
class CentreTeacherController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EducationalCentreRepository $centres,
        private readonly TeacherRepository $teachers,
        private readonly GroupRepository $groups,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly TranslatorInterface $translator,
        private readonly TenantContext $tenantContext,
        private readonly CentreTeacherImporter $importer,
        private readonly GroupAssignmentImporter $assignmentImporter,
        private readonly TeacherFormValidator $validator,
        private readonly PendingImports $pendingImports,
        private readonly TeacherReplacement $replacement,
        private readonly TeacherSubstitutionRepository $substitutions,
    ) {}

    #[Route('', name: 'app_admin_centre_teachers_index')]
    public function index(string $centreId): Response
    {
        $centre = $this->requireCentre($centreId);

        return $this->render('admin/centre_teacher/index.html.twig', ['centre' => $centre]);
    }

    #[Route('/añadir', name: 'app_admin_centre_teachers_add', methods: ['POST'])]
    public function add(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);

        if (!$this->isCsrfTokenValid('add_centre_teacher', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $username = trim($request->request->getString('username'));
        $teacher  = $username !== '' ? $this->teachers->findByUsername($username) : null;

        if ($teacher === null) {
            return $this->redirectToRoute('app_admin_centre_teachers_register', [
                'centreId' => $centre->getId(),
                'username' => $username,
            ]);
        }

        $year = $centre->getActiveAcademicYear();
        if (!$year->getTeachers()->contains($teacher)) {
            $year->addTeacher($teacher);
            $this->em->flush();
            $this->addFlash('success', $this->t('centre_teachers.flash.added'));
        }

        return $this->redirectToRoute('app_admin_centre_teachers_index', ['centreId' => $centre->getId()]);
    }

    /** CSV de ejemplo con las columnas que lee la importación (el formato de exportación de Séneca). */
    #[Route('/plantilla', name: 'app_admin_centre_teachers_import_template')]
    public function importTemplate(string $centreId, CsvTemplateResponse $csv): Response
    {
        $centre = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);

        return $csv->create(
            'plantilla-docentes.csv',
            [CentreTeacherImporter::COLUMN_NAME, CentreTeacherImporter::COLUMN_USERNAME, CentreTeacherImporter::COLUMN_EMAIL],
            [
                ['Pérez Gómez, Marta', 'mperez001', 'marta.perez@ejemplo.org'],
                ['Sánchez Ruiz, Pablo', 'psanchez002', 'pablo.sanchez@ejemplo.org'],
            ],
        );
    }

    #[Route('/importar', name: 'app_admin_centre_teachers_import')]
    public function import(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);

        if (!$request->isMethod('POST')) {
            return $this->render('admin/centre_teacher/import.html.twig', ['centre' => $centre]);
        }

        $year = $centre->getActiveAcademicYear();
        /** @var Teacher $currentUser */
        $currentUser = $this->getUser();

        // ── Paso 2: confirmación de la vista previa ──────────────────────────
        if ($request->request->getString('import_confirmed') === '1') {
            if (!$this->isCsrfTokenValid('import_centre_teachers_confirm', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $content = $this->pendingImports->consume(PendingImports::TEACHERS, $request->request->getString('import_id'));
            if ($content === null) {
                $this->addFlash('error', $this->t('centre_teachers.import.error.expired'));

                return $this->redirectToRoute('app_admin_centre_teachers_import', ['centreId' => $centre->getId()]);
            }

            try {
                $parsed = $this->importer->parse($content);
            } catch (\InvalidArgumentException) {
                $this->addFlash('error', $this->t('centre_teachers.import.error.expired'));

                return $this->redirectToRoute('app_admin_centre_teachers_import', ['centreId' => $centre->getId()]);
            }

            $plan    = $this->importer->plan($year, $parsed['rows']);
            $summary = $this->importer->apply(
                $year,
                $plan,
                array_map('strval', $request->request->all('usernames')),
                $request->request->getBoolean('import_email'),
                $request->request->getBoolean('remove_missing'),
                array_map('strval', $request->request->all('remove_teachers')),
                $currentUser,
            );
            $this->em->flush();

            $this->addFlash('success', $this->translator->trans('centre_teachers.import.flash.summary', [
                '%created%' => $summary['created'],
                '%added%'   => $summary['added'],
                '%emails%'  => $summary['emails'],
                '%removed%' => $summary['removed'],
                '%skipped%' => $parsed['skipped'],
            ], 'admin'));

            return $this->redirectToRoute('app_admin_centre_teachers_index', ['centreId' => $centre->getId()]);
        }

        // ── Paso 1: subida del fichero → vista previa ────────────────────────
        if (!$this->isCsrfTokenValid('import_centre_teachers', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $file = $request->files->get('csv');
        if ($file === null || !$file->isValid()) {
            $this->addFlash('error', $this->t('centre_teachers.import.error.no_file'));

            return $this->render('admin/centre_teacher/import.html.twig', ['centre' => $centre]);
        }

        $content = (string) file_get_contents($file->getPathname());

        try {
            $parsed = $this->importer->parse($content);
        } catch (\InvalidArgumentException $e) {
            $missing = str_starts_with($e->getMessage(), 'missing:') ? substr($e->getMessage(), 8) : null;
            $this->addFlash('error', $missing !== null
                ? $this->t('centre_teachers.import.error.missing_column') . ' «' . $missing . '»'
                : $this->t('centre_teachers.import.error.empty_file'));

            return $this->redirectToRoute('app_admin_centre_teachers_import', ['centreId' => $centre->getId()]);
        }

        $plan = $this->importer->plan($year, $parsed['rows']);

        return $this->render('admin/centre_teacher/import_preview.html.twig', [
            'centre'     => $centre,
            'importId'   => $this->pendingImports->save(PendingImports::TEACHERS, $content),
            'plan'       => $plan,
            'skipped'    => $parsed['skipped'],
            'hasEmail'   => array_filter($plan, static fn (TeacherImportRow $r): bool => $r->email !== null) !== [],
            'candidates' => $this->importer->findRemovalCandidates($year, $plan, $currentUser),
        ]);
    }

    /** CSV de ejemplo con las columnas que lee la importación de asignaciones (formato de «Materia y grupos» de Séneca). */
    #[Route('/importar-asignaciones/plantilla', name: 'app_admin_centre_teachers_import_assignments_template')]
    public function importAssignmentsTemplate(string $centreId, CsvTemplateResponse $csv): Response
    {
        $centre = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);

        return $csv->create(
            'plantilla-asignaciones-docentes.csv',
            ['Unidad', 'Profesor/a'],
            [
                ['1º DAW A', 'Pérez Gómez, Marta'],
                ['1º DAW A', 'Sánchez Ruiz, Pablo'],
            ],
        );
    }

    #[Route('/importar-asignaciones', name: 'app_admin_centre_teachers_import_assignments')]
    public function importAssignments(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);

        if (!$request->isMethod('POST')) {
            return $this->render('admin/centre_teacher/import_assignments.html.twig', ['centre' => $centre]);
        }

        $back = fn (): Response => $this->redirectToRoute('app_admin_centre_teachers_import_assignments', ['centreId' => $centre->getId()]);

        // ── Paso 2: confirmación de la vista previa ──────────────────────────
        if ($request->request->getString('import_confirmed') === '1') {
            if (!$this->isCsrfTokenValid('import_teacher_assignments_confirm', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $content = $this->pendingImports->consume(PendingImports::ASSIGNMENTS, $request->request->getString('import_id'));
            if ($content === null) {
                $this->addFlash('error', $this->t('centre_teachers.import_assignments.error.expired'));

                return $back();
            }

            try {
                $parsed = $this->assignmentImporter->parse($content);
            } catch (\InvalidArgumentException) {
                $this->addFlash('error', $this->t('centre_teachers.import_assignments.error.expired'));

                return $back();
            }

            $plan   = $this->assignmentImporter->plan($centre, $parsed['rows']);
            $linked = $this->assignmentImporter->apply($plan, array_map('strval', $request->request->all('assignments')));
            $this->em->flush();

            $this->addFlash('success', $this->translator->trans('centre_teachers.import_assignments.flash.summary', [
                '%linked%'  => $linked,
                '%skipped%' => $parsed['skipped'],
            ], 'admin'));

            return $this->redirectToRoute('app_admin_centre_teachers_index', ['centreId' => $centre->getId()]);
        }

        // ── Paso 1: subida del fichero → vista previa ────────────────────────
        if (!$this->isCsrfTokenValid('import_teacher_assignments', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $file = $request->files->get('csv');
        if ($file === null || !$file->isValid()) {
            $this->addFlash('error', $this->t('centre_teachers.import_assignments.error.no_file'));

            return $this->render('admin/centre_teacher/import_assignments.html.twig', ['centre' => $centre]);
        }

        $content = (string) file_get_contents($file->getPathname());

        try {
            $parsed = $this->assignmentImporter->parse($content);
        } catch (\InvalidArgumentException $e) {
            $missing = str_starts_with($e->getMessage(), 'missing:') ? substr($e->getMessage(), 8) : null;
            $this->addFlash('error', $missing !== null
                ? $this->t('centre_teachers.import_assignments.error.missing_column') . ' «' . $missing . '»'
                : $this->t('centre_teachers.import_assignments.error.empty_file'));

            return $back();
        }

        $plan = $this->assignmentImporter->plan($centre, $parsed['rows']);

        return $this->render('admin/centre_teacher/import_assignments_preview.html.twig', [
            'centre'   => $centre,
            'importId' => $this->pendingImports->save(PendingImports::ASSIGNMENTS, $content),
            'plan'     => $plan,
            'skipped'  => $parsed['skipped'],
        ]);
    }

    #[Route('/registrar', name: 'app_admin_centre_teachers_register')]
    public function register(string $centreId, Request $request): Response
    {
        $centre = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);

        $errors = [];
        $values = [
            'first_name' => '',
            'last_name'  => '',
            'username'   => trim($request->query->getString('username')),
            'email'      => '',
            'password'   => '',
        ];
        $flags = ['admin' => false, 'active' => true, 'external' => true, 'force_password_change' => true];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('register_centre_teacher', $request->request->getString('_token'))) {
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
                'admin'    => false,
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
                $centre->getActiveAcademicYear()->addTeacher($teacher);
                $this->em->flush();

                $this->addFlash('success', $this->t('centre_teachers.flash.registered_and_added'));

                return $this->redirectToRoute('app_admin_centre_teachers_index', ['centreId' => $centre->getId()]);
            }
        }

        return $this->render('admin/centre_teacher/register.html.twig', [
            'centre' => $centre,
            'errors' => $errors,
            'values' => $values,
            'flags'  => $flags,
        ]);
    }

    #[Route('/{teacherId}/editar', name: 'app_admin_centre_teachers_edit')]
    public function edit(string $centreId, string $teacherId, Request $request): Response
    {
        $centre  = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);
        $teacher = $this->teachers->findById($teacherId);

        if ($teacher === null || !$centre->getActiveAcademicYear()->getTeachers()->contains($teacher)) {
            throw $this->createNotFoundException();
        }

        $allGroups      = $this->groups->findByActiveYearOfCentreWithProgramme($centre);
        $currentGroupIds = [];
        foreach ($allGroups as $group) {
            if ($group->getTeachers()->contains($teacher)) {
                $currentGroupIds[] = $group->getId()->toRfc4122();
            }
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('edit_centre_teacher_groups_' . $teacherId, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $submittedIds = $request->request->all('group_ids');
            $submittedIds = array_filter(array_map('strval', $submittedIds));

            foreach ($allGroups as $group) {
                $id       = $group->getId()->toRfc4122();
                $isIn     = $group->getTeachers()->contains($teacher);
                $selected = in_array($id, $submittedIds, true);

                if ($selected && !$isIn) {
                    $group->addTeacher($teacher);
                } elseif (!$selected && $isIn) {
                    $group->removeTeacher($teacher);
                }
            }

            $this->em->flush();
            $this->addFlash('success', $this->t('centre_teachers.flash.groups_updated'));

            return $this->redirectToRoute('app_admin_centre_teachers_edit', [
                'centreId'  => $centre->getId(),
                'teacherId' => $teacherId,
            ]);
        }

        return $this->render('admin/centre_teacher/edit.html.twig', [
            'centre'          => $centre,
            'teacher'         => $teacher,
            'all_groups'      => $allGroups,
            'current_group_ids' => $currentGroupIds,
        ]);
    }

    #[Route('/{teacherId}/quitar', name: 'app_admin_centre_teachers_remove', methods: ['POST'])]
    public function remove(string $centreId, string $teacherId, Request $request): Response
    {
        $centre  = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);
        $teacher = $this->teachers->findById($teacherId);

        if ($teacher === null) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('remove_centre_teacher_' . $teacher->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $year = $centre->getActiveAcademicYear();
        if ($year !== null && $year->getTeachers()->contains($teacher)) {
            try {
                $ended = $this->replacement->atomically(function () use ($teacher, $year): array {
                    $ended = $this->replacement->endForLeaver($teacher, $year);
                    $year->removeTeacher($teacher);

                    return $ended;
                });
            } catch (OptimisticLockException) {
                return $this->conflict($centreId);
            }
            foreach ($ended as $substitution) {
                $this->addFlash('success', $this->t(
                    $substitution->getSubstitute() === $teacher ? 'centre_teachers.substitution.flash.ended' : 'centre_teachers.substitution.flash.permanent',
                    self::names($substitution),
                ));
            }
        }

        $this->addFlash('success', $this->t('centre_teachers.flash.removed'));

        return $this->redirectToRoute('app_admin_centre_teachers_index', ['centreId' => $centre->getId()]);
    }

    /** Elegir quién sustituye a un docente, viendo antes lo que recibirá. */
    #[Route('/{teacherId}/sustituir', name: 'app_admin_centre_teachers_replace')]
    public function replace(string $centreId, string $teacherId, Request $request): Response
    {
        $centre = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);
        /** @var AcademicYear $year */
        $year    = $centre->getActiveAcademicYear();
        $teacher = $this->teachers->findByAcademicYearAndId($year, $teacherId);
        if ($teacher === null) {
            throw $this->createNotFoundException();
        }

        $error        = null;
        $substituteId = $request->request->getString('substitute');
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('replace_centre_teacher_' . $teacher->getId(), $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $substitute = Uuid::isValid($substituteId) ? $this->teachers->findByAcademicYearAndId($year, $substituteId) : null;
            try {
                if ($substitute === null) {
                    throw new TeacherReplacementException(TeacherReplacementException::INVALID_SUBSTITUTE);
                }
                $substitution = $this->replacement->start($teacher, $substitute, $year);
                $this->addFlash('success', $this->t('centre_teachers.substitution.flash.started', self::names($substitution)));

                return $this->redirectToRoute('app_admin_centre_teachers_substitution', [
                    'centreId'       => $centre->getId(),
                    'substitutionId' => $substitution->getId(),
                ]);
            } catch (TeacherReplacementException $e) {
                $error = $this->t($e->getMessage(), $e->parameters());
            } catch (OptimisticLockException) {
                return $this->conflict($centreId);
            }
        }

        return $this->render('admin/centre_teacher/replace.html.twig', [
            'centre'       => $centre,
            'teacher'      => $teacher,
            'candidates'   => $this->replacement->candidatesFor($teacher, $year),
            'items'        => $this->replacement->preview($teacher, $year),
            'substituteId' => $substituteId,
            'error'        => $error,
        ], new Response(status: $error !== null ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/sustituciones/{substitutionId}', name: 'app_admin_centre_teachers_substitution', methods: ['GET'])]
    public function substitution(string $centreId, string $substitutionId): Response
    {
        [$centre, $substitution] = $this->requireSubstitution($centreId, $substitutionId);

        return $this->render('admin/centre_teacher/substitution.html.twig', [
            'centre'       => $centre,
            'substitution' => $substitution,
            'breakdown'    => $this->replacement->breakdown($substitution),
        ]);
    }

    #[Route('/sustituciones/{substitutionId}/terminar', name: 'app_admin_centre_teachers_substitution_end', methods: ['POST'])]
    public function endSubstitution(string $centreId, string $substitutionId, Request $request): Response
    {
        [$centre, $substitution] = $this->requireSubstitution($centreId, $substitutionId);
        if (!$this->isCsrfTokenValid('end_substitution_' . $substitution->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->replacement->end($substitution);
        } catch (OptimisticLockException) {
            return $this->conflict($centreId);
        }
        $this->addFlash('success', $this->t('centre_teachers.substitution.flash.ended', self::names($substitution)));

        return $this->redirectToRoute('app_admin_centre_teachers_index', ['centreId' => $centre->getId()]);
    }

    /** Alguien ha guardado a la vez uno de los puestos que cambian de tutor. */
    private function conflict(string $centreId): Response
    {
        $this->addFlash('error', $this->t('centre_teachers.substitution.flash.conflict'));

        return $this->redirectToRoute('app_admin_centre_teachers_index', ['centreId' => $centreId]);
    }

    /** @return array{EducationalCentre, TeacherSubstitution} */
    private function requireSubstitution(string $centreId, string $substitutionId): array
    {
        $centre = $this->requireCentreWithActiveYear($centreId);
        $this->denyIfViewingPastYear($centre);
        /** @var AcademicYear $year */
        $year = $centre->getActiveAcademicYear();

        return [$centre, $this->substitutions->findOpenByYearAndId($year, $substitutionId) ?? throw $this->createNotFoundException()];
    }

    /** @return array<string, string> */
    private static function names(TeacherSubstitution $substitution): array
    {
        return [
            '%name%'       => $substitution->getReplaced()->getName()->full(),
            '%substitute%' => $substitution->getSubstitute()->getName()->full(),
        ];
    }

    private function requireCentre(string $centreId): EducationalCentre
    {
        $centre = $this->centres->findById($centreId);
        if ($centre === null) {
            throw $this->createNotFoundException();
        }

        $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $centre);

        return $centre;
    }

    private function requireCentreWithActiveYear(string $centreId): EducationalCentre
    {
        $centre = $this->requireCentre($centreId);
        if ($centre->getActiveAcademicYear() === null) {
            throw $this->createNotFoundException('No active academic year');
        }

        return $centre;
    }

    private function denyIfViewingPastYear(EducationalCentre $centre): void
    {
        if ($this->tenantContext->isViewingNonActiveYear($centre)) {
            throw $this->createAccessDeniedException('Write operations are not allowed when viewing a past academic year.');
        }
    }

    /** @param array<string, string> $parameters */
    private function t(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'admin');
    }
}
