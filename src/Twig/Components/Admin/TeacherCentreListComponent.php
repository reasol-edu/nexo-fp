<?php

declare(strict_types=1);

namespace App\Twig\Components\Admin;

use App\Entity\EducationalCentre;
use App\Entity\Teacher;
use App\Entity\TeacherSubstitution;
use App\Pagination\Paginator;
use App\Repository\TeacherRepository;
use App\Repository\TeacherSubstitutionRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\AppSettings;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
class TeacherCentreListComponent extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public EducationalCentre $centre;

    #[LiveProp(writable: true)]
    public string $search = '';

    #[LiveProp(writable: true)]
    public int $page = 1;

    public function __construct(
        private readonly TeacherRepository $teachers,
        private readonly TeacherSubstitutionRepository $substitutions,
        private readonly AppSettings $appSettings,
        private readonly TenantContext $tenantContext,
    ) {}

    public function mount(EducationalCentre $centre): void
    {
        $this->centre = $centre;
        $this->authorize();
    }

    /** También en cada petición AJAX: el estado firmado de la página sigue valiendo aunque se pierdan los permisos. */
    #[PostHydrate]
    public function authorize(): void
    {
        $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $this->centre);
    }

    /** @return Paginator<Teacher> */
    public function getPagination(): Paginator
    {
        $year = $this->tenantContext->getViewYear($this->centre);
        if ($year === null) {
            return new Paginator($this->teachers->findNoneQuery(), 1, (int) $this->appSettings->get('page.size'));
        }

        return new Paginator(
            $this->teachers->createByAcademicYearFilteredQuery(
                $year,
                trim($this->search),
            ),
            max(1, $this->page),
            (int) $this->appSettings->get('page.size'),
        );
    }

    /**
     * Las sustituciones en curso, por el id de cada uno de sus docentes.
     *
     * @return array{replaced: array<string, TeacherSubstitution>, substitute: array<string, list<TeacherSubstitution>>}
     */
    public function getSubstitutions(): array
    {
        $result = ['replaced' => [], 'substitute' => []];
        $year   = $this->tenantContext->getViewYear($this->centre);
        foreach ($year !== null ? $this->substitutions->findOpenByAcademicYear($year) : [] as $substitution) {
            $result['replaced'][$substitution->getReplaced()->getId()->toRfc4122()]       = $substitution;
            $result['substitute'][$substitution->getSubstitute()->getId()->toRfc4122()][] = $substitution;
        }

        return $result;
    }

    #[LiveAction]
    public function resetPage(): void
    {
        $this->page = 1;
    }

    #[LiveAction]
    public function setPage(#[LiveArg] int $page): void
    {
        $this->page = max(1, $page);
    }
}
