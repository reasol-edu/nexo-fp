<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\EducationalCentre;
use App\Repository\AcademicYearRepository;

/**
 * Los primeros pasos del manual aplicados a un centro: qué está hecho y qué falta para empezar a trabajar en su curso
 * activo. Se deduce de los datos, así que nadie tiene que marcar nada y vuelve a aparecer al empezar un curso.
 */
final class CentreSetupChecklist
{
    public function __construct(
        private readonly AcademicYearRepository $years,
    ) {}

    /**
     * @return list<array{key: string, done: bool, count: int, missing: int, route: string, params: array<string, string>}>|null
     *         null si el centro no tiene curso activo (lo crea un administrador global)
     */
    public function build(EducationalCentre $centre): ?array
    {
        $year = $centre->getActiveAcademicYear();
        if ($year === null) {
            return null;
        }

        $n    = $this->years->countForSetup($year);
        $id   = ['centreId' => $centre->getId()->toRfc4122()];
        $step = static fn (string $key, int $count, int $missing, string $route, array $params = []): array => [
            'key' => $key, 'done' => $count > 0 && $missing === 0, 'count' => $count, 'missing' => $missing, 'route' => $route, 'params' => $params,
        ];

        return [
            $step('teachers', $n['teachers'], 0, 'app_admin_centre_teachers_index', $id),
            $step('offer', $n['groups'], 0, 'app_admin_families_index', $id),
            $step('coordinators', $n['levels'], $n['levels_without_coordinator'], 'app_admin_families_index', $id),
            $step('tutors', $n['groups'], $n['groups_without_tutor'], 'app_admin_families_index', $id),
            $step('students', $n['students'], 0, 'app_admin_students_index', $id),
            $step('companies', $n['companies'], 0, 'app_companies_index'),
            $step('stays', $n['stays'], 0, 'app_stays_index'),
        ];
    }
}
