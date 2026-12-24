<?php

declare(strict_types=1);

namespace App\Twig;

use App\Security\ContentSecurityPolicy;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** `csp_nonce()`: el nonce que lleva todo `<script>` de una página, incluido el importmap. */
final class ContentSecurityPolicyExtension extends AbstractExtension
{
    public function __construct(
        private readonly ContentSecurityPolicy $policy,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('csp_nonce', $this->policy->nonce(...)),
        ];
    }
}
