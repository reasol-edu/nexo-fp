<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CentreSettingValue;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\SettingDefinition;
use App\Entity\SettingImage;
use App\Entity\SettingType;
use App\Repository\CentreSettingValueRepository;
use App\Repository\GlobalSettingValueRepository;
use App\Repository\SettingDefinitionRepository;
use App\Repository\SettingImageRepository;
use App\Security\Voter\EducationalCentreVoter;
use App\Service\AppSettings;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Subir, quitar y servir las imágenes de los ajustes (los logotipos de los informes). Solo PNG y JPEG: un SVG puede llevar scripts. */
final class SettingImageController extends AbstractController
{
    private const int MAX_BYTES = 2 * 1024 * 1024;
    private const int MAX_SIDE  = 2000;

    public function __construct(
        private readonly SettingDefinitionRepository $definitions,
        private readonly GlobalSettingValueRepository $globalValues,
        private readonly CentreSettingValueRepository $centreValues,
        private readonly SettingImageRepository $images,
        private readonly AppSettings $settings,
        private readonly TenantContext $tenant,
        private readonly EntityManagerInterface $em,
        private readonly TranslatorInterface $translator,
    ) {}

    /** La dirección es el hash del contenido, así que nunca cambia y se puede guardar en la caché. */
    #[Route('/logotipos/{hash}', name: 'app_setting_image', requirements: ['hash' => '[0-9a-f]{64}'], methods: ['GET'])]
    public function show(string $hash): Response
    {
        $image = $this->images->findByHash($hash) ?? throw $this->createNotFoundException();

        $response = new Response($image->getContent(), Response::HTTP_OK, [
            'Content-Type'            => $image->getMimeType(),
            'X-Content-Type-Options'  => 'nosniff',
        ]);
        $response->setPrivate()->setMaxAge(86400)->setImmutable();

        return $response;
    }

    #[Route('/admin/ajustes/imagenes/{key}', name: 'app_admin_settings_image', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function updateGlobal(string $key, Request $request): Response
    {
        $this->update($key, 'global', null, $request);

        return $this->redirectToRoute('app_admin_settings');
    }

    #[Route('/mi-centro/ajustes/imagenes/{key}', name: 'app_educational_centre_settings_image', methods: ['POST'])]
    public function updateCentre(string $key, Request $request): Response
    {
        $centre = $this->tenant->getSelectedCentre() ?? throw $this->createAccessDeniedException();
        $this->denyAccessUnlessGranted(EducationalCentreVoter::SECTION, $centre);
        $this->update($key, 'centre', $centre, $request);

        return $this->redirectToRoute('app_educational_centre_settings');
    }

    private function update(string $key, string $scope, ?EducationalCentre $centre, Request $request): void
    {
        $definition = $this->definitions->findByKeyAndScope($key, $scope);
        if ($definition === null || $definition->getType() !== SettingType::Image) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('setting_image_' . $key, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $global = $this->globalValues->findByDefinition($definition);
        if ($centre !== null && $global?->isLocked() === true) {
            throw $this->createAccessDeniedException();
        }
        $value = $centre === null ? $global : $this->centreValues->findByDefinitionAndCentre($definition, $centre);

        if ($request->request->has('remove')) {
            if ($value !== null) {
                $this->em->remove($value);
            }
            $message = 'settings.image.removed';
        } else {
            $image = $this->readUpload($request->files->get('image'));
            if (\is_string($image)) {
                $this->addFlash('error', $this->translator->trans($image, [], 'settings'));

                return;
            }
            $value ??= $this->newValue($definition, $centre);
            $value->setValue($image->getHash());
            $this->em->persist($value);
            if ($this->images->findByHash($image->getHash()) === null) {
                $this->em->persist($image);
            }
            $message = 'settings.image.uploaded';
        }

        $this->em->flush();
        $this->images->deleteUnused();
        $this->settings->invalidate();
        $this->addFlash('success', $this->translator->trans($message, [], 'settings'));
    }

    private function newValue(SettingDefinition $definition, ?EducationalCentre $centre): GlobalSettingValue|CentreSettingValue
    {
        return $centre === null
            ? (new GlobalSettingValue())->setDefinition($definition)
            : (new CentreSettingValue())->setDefinition($definition)->setCentre($centre);
    }

    /** @return SettingImage|string la imagen, o la clave del texto que explica por qué no vale */
    private function readUpload(mixed $file): SettingImage|string
    {
        if (!$file instanceof UploadedFile) {
            return 'settings.image.error.missing';
        }
        if (!$file->isValid() || $file->getSize() > self::MAX_BYTES) {
            return 'settings.image.error.too_large';
        }

        // El tipo se reconoce por el contenido, no por lo que diga el navegador.
        $content = $file->getContent();
        $size    = @getimagesizefromstring($content);
        if ($size === false || !\in_array($size['mime'], ['image/png', 'image/jpeg'], true)) {
            return 'settings.image.error.type';
        }
        if (max($size[0], $size[1]) > self::MAX_SIDE) {
            return 'settings.image.error.side';
        }

        return new SettingImage($content, $size['mime']);
    }
}
