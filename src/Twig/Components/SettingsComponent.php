<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\CentreSettingValue;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\SettingDefinition;
use App\Entity\SettingType;
use App\Entity\Teacher;
use App\Entity\TeacherSettingValue;
use App\Repository\CentreSettingValueRepository;
use App\Repository\GlobalSettingValueRepository;
use App\Repository\SettingDefinitionRepository;
use App\Repository\TeacherSettingValueRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\AppSettings;
use App\Service\Pdf\PdfLayoutBuilder;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
class SettingsComponent extends AbstractController
{
    use DefaultActionTrait;

    /** 'global' | 'centre' | 'teacher' */
    #[LiveProp]
    public string $scope = 'teacher';

    /** Key of the last saved/reset setting — used for inline feedback. */
    #[LiveProp]
    public string $lastSaved = '';

    /** Key of the setting that last failed validation — used for inline error feedback. */
    #[LiveProp]
    public string $lastError = '';

    public function __construct(
        private readonly SettingDefinitionRepository   $definitions,
        private readonly GlobalSettingValueRepository  $globalValues,
        private readonly CentreSettingValueRepository  $centreValues,
        private readonly TeacherSettingValueRepository $teacherValues,
        private readonly EntityManagerInterface $em,
        private readonly TenantContext $tenant,
        private readonly Security $security,
        private readonly AppSettings $appSettings,
        private readonly PdfLayoutBuilder $pdfLayout,
        #[Autowire(service: 'html_sanitizer.sanitizer.app.report_layout')]
        private readonly HtmlSanitizerInterface $layoutSanitizer,
    ) {}

    /**
     * En cada petición AJAX (la primera carga ya la autoriza el controlador de cada pantalla). El ámbito «centre»
     * se refiere al centro activo de la sesión, que puede haber cambiado desde que se abrió la página a otro
     * donde no se tiene permiso.
     */
    #[PostHydrate]
    public function authorize(): void
    {
        match ($this->scope) {
            'global'  => $this->denyAccessUnlessGranted('ROLE_ADMIN'),
            'centre'  => $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $this->requireCentre()),
            'teacher' => $this->requireTeacher(),
            default   => throw $this->createNotFoundException(),
        };
    }

    /**
     * Returns rows for the current scope, each row containing the definition,
     * the stored raw value (null = not set), lock state and parent-lock origin.
     *
     * @return list<array{definition: SettingDefinition, storedValue: ?string, inheritedValue: string, effectiveValue: string, isLocked: bool, parentLock: ?string}>
     */
    public function getRows(): array
    {
        $defs          = $this->definitions->findByScope($this->scope);
        $storedMap     = $this->loadStoredMap();
        $parentLockMap = $this->loadParentLockMap();
        $inheritedMap  = $this->loadInheritedMap();
        $rows          = [];

        foreach ($defs as $def) {
            $key            = $def->getKey();
            $storedValue    = $storedMap[$key] ?? null;
            $stored         = $storedValue?->getValue();
            $parentLockInfo = $parentLockMap[$key] ?? null;
            $inherited      = $inheritedMap[$key] ?? $def->getDefaultValue();
            if ($def->getType() === SettingType::Layout && $inherited === '') {
                $inherited = $this->pdfLayout->defaultFor($key);
            }

            $rows[] = [
                'definition'     => $def,
                'storedValue'    => $stored,
                'inheritedValue' => $inherited,
                'effectiveValue' => $parentLockInfo !== null
                                        ? $parentLockInfo['value']
                                        : ($stored ?? $inherited),
                'isLocked'       => $storedValue !== null
                                        && method_exists($storedValue, 'isLocked')
                                        && $storedValue->isLocked(),
                'parentLock'     => $parentLockInfo !== null ? $parentLockInfo['origin'] : null,
            ];
        }

        return $rows;
    }

    /**
     * Saves or resets a setting value for the current scope.
     * An empty string or '__default__' removes the stored value.
     */
    #[LiveAction]
    public function save(#[LiveArg] string $key, #[LiveArg] string $value): void
    {
        if (isset($this->loadParentLockMap()[$key])) {
            return;
        }

        $def = $this->definitions->findByKeyAndScope($key, $this->scope);
        // Las imágenes tienen sus propios formularios (SettingImageController).
        if ($def === null || $def->getType() === SettingType::Image) {
            return;
        }
        if ($def->getType() === SettingType::Layout) {
            $value = $this->layoutSanitizer->sanitize($value);
        }
        $isReset = $value === '' || $value === '__default__';

        if ($isReset) {
            $storedEntity = $this->loadStoredMap()[$key] ?? null;
            if ($storedEntity !== null && method_exists($storedEntity, 'isLocked') && $storedEntity->isLocked()) {
                return;
            }

            $this->removeValue($def);
            $this->lastError = '';
        } else {
            if (!$def->isValueValid($value)) {
                $this->lastError = $key;

                return;
            }

            $this->lastError = '';
            $this->upsertValue($def, $value);
        }

        $this->em->flush();
        $this->appSettings->invalidate();
        $this->lastSaved = $key;
    }

    #[LiveAction]
    public function toggleLock(#[LiveArg] string $key): void
    {
        $def = $this->definitions->findByKeyAndScope($key, $this->scope);
        if ($def === null) {
            return;
        }

        match ($this->scope) {
            'global'  => $this->toggleGlobalLock($def),
            'centre'  => $this->toggleCentreLock($def),
            default   => null,
        };

        $this->em->flush();
        $this->appSettings->invalidate();
    }

    /**
     * Lo que dice cada marcador en la vista previa del encabezado y el pie de los informes; de los logotipos, su dirección.
     *
     * @return array<string, string>
     */
    public function getLayoutSample(): array
    {
        $sample = $this->pdfLayout->sample($this->scope === 'centre' ? $this->requireCentre() : null);
        foreach (array_keys(PdfLayoutBuilder::LOGOS) as $marker) {
            $sample[$marker] = $sample[$marker] === '' ? '' : $this->generateUrl('app_setting_image', ['hash' => $sample[$marker]]);
        }

        return $sample;
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /** @return array<string, string> valor que se aplica por clave mientras este nivel no tenga uno propio */
    private function loadInheritedMap(): array
    {
        $values = $this->scope === 'global' ? [] : $this->globalValues->findAllIndexedByKey();
        $centre = $this->scope === 'teacher' ? $this->tenant->getSelectedCentre() : null;
        if ($centre !== null) {
            $values = array_merge($values, $this->centreValues->findByCentreIndexedByKey($centre));
        }

        return array_map(static fn (GlobalSettingValue|CentreSettingValue $value): string => $value->getValue(), $values);
    }

    private function upsertValue(SettingDefinition $def, string $value): void
    {
        match ($this->scope) {
            'global'  => $this->upsertGlobal($def, $value),
            'centre'  => $this->upsertCentre($def, $value),
            'teacher' => $this->upsertTeacher($def, $value),
            default   => null,
        };
    }

    private function removeValue(SettingDefinition $def): void
    {
        match ($this->scope) {
            'global'  => $this->removeGlobal($def),
            'centre'  => $this->removeCentre($def),
            'teacher' => $this->removeTeacher($def),
            default   => null,
        };
    }

    private function upsertGlobal(SettingDefinition $def, string $value): void
    {
        $entity = $this->globalValues->findByDefinition($def)
            ?? (new GlobalSettingValue())->setDefinition($def);

        $entity->setValue($value);
        $this->em->persist($entity);
    }

    private function upsertCentre(SettingDefinition $def, string $value): void
    {
        $centre = $this->requireCentre();
        $entity = $this->centreValues->findByDefinitionAndCentre($def, $centre)
            ?? (new CentreSettingValue())->setDefinition($def)->setCentre($centre);

        $entity->setValue($value);
        $this->em->persist($entity);
    }

    private function upsertTeacher(SettingDefinition $def, string $value): void
    {
        $teacher = $this->requireTeacher();
        $entity  = $this->teacherValues->findByDefinitionAndTeacher($def, $teacher)
            ?? (new TeacherSettingValue())->setDefinition($def)->setTeacher($teacher);

        $entity->setValue($value);
        $this->em->persist($entity);
    }

    private function removeGlobal(SettingDefinition $def): void
    {
        $entity = $this->globalValues->findByDefinition($def);
        if ($entity !== null) {
            $this->em->remove($entity);
        }
    }

    private function removeCentre(SettingDefinition $def): void
    {
        $entity = $this->centreValues->findByDefinitionAndCentre($def, $this->requireCentre());
        if ($entity !== null) {
            $this->em->remove($entity);
        }
    }

    private function removeTeacher(SettingDefinition $def): void
    {
        $entity = $this->teacherValues->findByDefinitionAndTeacher($def, $this->requireTeacher());
        if ($entity !== null) {
            $this->em->remove($entity);
        }
    }

    private function toggleGlobalLock(SettingDefinition $def): void
    {
        $entity = $this->globalValues->findByDefinition($def);
        if ($entity === null) {
            $entity = (new GlobalSettingValue())
                ->setDefinition($def)
                ->setValue($def->getDefaultValue())
                ->setLocked(true);
            $this->em->persist($entity);
            return;
        }
        $entity->setLocked(!$entity->isLocked());
    }

    private function toggleCentreLock(SettingDefinition $def): void
    {
        $centre = $this->requireCentre();
        $entity = $this->centreValues->findByDefinitionAndCentre($def, $centre);
        if ($entity === null) {
            $entity = (new CentreSettingValue())
                ->setDefinition($def)
                ->setCentre($centre)
                ->setValue($def->getDefaultValue())
                ->setLocked(true);
            $this->em->persist($entity);
            return;
        }
        $entity->setLocked(!$entity->isLocked());
    }

    /**
     * Returns a map of keys locked by a parent scope.
     *
     * @return array<string, array{origin: 'global'|'centre', value: string}>
     */
    private function loadParentLockMap(): array
    {
        $result = [];

        if (in_array($this->scope, ['centre', 'teacher'], true)) {
            foreach ($this->globalValues->findAllIndexedByKey() as $key => $v) {
                if ($v->isLocked()) {
                    $result[$key] = ['origin' => 'global', 'value' => $v->getValue()];
                }
            }
        }

        if ($this->scope === 'teacher') {
            $centre = $this->tenant->getSelectedCentre();
            if ($centre !== null) {
                foreach ($this->centreValues->findByCentreIndexedByKey($centre) as $key => $v) {
                    if ($v->isLocked() && !isset($result[$key])) {
                        $result[$key] = ['origin' => 'centre', 'value' => $v->getValue()];
                    }
                }
            }
        }

        return $result;
    }

    /** @return array<string, GlobalSettingValue|CentreSettingValue|TeacherSettingValue> */
    private function loadStoredMap(): array
    {
        return match ($this->scope) {
            'global'  => $this->globalValues->findAllIndexedByKey(),
            'centre'  => $this->centreValues->findByCentreIndexedByKey($this->requireCentre()),
            'teacher' => $this->teacherValues->findByTeacherIndexedByKey($this->requireTeacher()),
            default   => [],
        };
    }

    private function requireCentre(): EducationalCentre
    {
        $centre = $this->tenant->getSelectedCentre();
        if ($centre === null) {
            throw $this->createAccessDeniedException();
        }

        return $centre;
    }

    private function requireTeacher(): Teacher
    {
        $user = $this->security->getUser();
        if (!$user instanceof Teacher) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
