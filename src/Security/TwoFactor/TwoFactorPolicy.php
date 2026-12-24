<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\Teacher;
use App\Repository\EducationalCentreRepository;
use App\Service\AppSettingsInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\AuthenticationContextInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Condition\TwoFactorConditionInterface;

/**
 * Cuándo se usa la verificación en dos pasos, según dos ajustes globales, ambos desactivados por defecto:
 *
 * - `security.two_factor`: quien quiera la activa en su perfil. Con el ajuste desactivado no se pide código a nadie, pero lo
 *   configurado se conserva.
 * - `security.two_factor_admins`: además, es obligatoria para los administradores de la plataforma y de los centros. A quien
 *   le falte se le lleva a configurarla (RequireTwoFactorSubscriber); nunca se le deja fuera.
 */
final class TwoFactorPolicy implements TwoFactorConditionInterface
{
    public const string AVAILABLE       = 'security.two_factor';
    public const string REQUIRED_ADMINS = 'security.two_factor_admins';

    public function __construct(
        private readonly AppSettingsInterface $settings,
        private readonly EducationalCentreRepository $centres,
    ) {}

    public function isAvailable(): bool
    {
        return $this->settings->getGlobal(self::AVAILABLE) === true;
    }

    public function isRequiredFor(Teacher $teacher): bool
    {
        return $this->isAvailable()
            && $this->settings->getGlobal(self::REQUIRED_ADMINS) === true
            && ($teacher->isAdmin() || $this->centres->isAdminOfAny($teacher));
    }

    public function shouldPerformTwoFactorAuthentication(AuthenticationContextInterface $context): bool
    {
        return $this->isAvailable();
    }
}
