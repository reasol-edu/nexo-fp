<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Teacher;
use App\Service\AppSettingsInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `ui_theme()`: el tema de quien ve la página («system», «light» o «dark»). Cada docente elige el suyo en sus ajustes; las
 * pantallas sin sesión usan el de la plataforma.
 */
final class ThemeExtension extends AbstractExtension
{
    public const string SETTING = 'display.theme';

    public function __construct(
        private readonly AppSettingsInterface $settings,
        private readonly Security $security,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('ui_theme', $this->theme(...)),
        ];
    }

    private function theme(): string
    {
        $user  = $this->security->getUser();
        $value = $user instanceof Teacher
            ? $this->settings->getForTeacher(self::SETTING, $user)
            : $this->settings->getGlobal(self::SETTING);

        return \is_string($value) ? $value : 'system';
    }
}
