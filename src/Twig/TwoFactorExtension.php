<?php

declare(strict_types=1);

namespace App\Twig;

use App\Security\TwoFactor\TwoFactorPolicy;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** `two_factor_available()`: ¿ofrece esta plataforma la verificación en dos pasos? */
final class TwoFactorExtension extends AbstractExtension
{
    public function __construct(
        private readonly TwoFactorPolicy $policy,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('two_factor_available', $this->policy->isAvailable(...)),
        ];
    }
}
