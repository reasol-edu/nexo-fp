<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\TrainingPosition;

/** Algo que se hereda al sustituir a un docente, para enseñarlo en las pantallas de sustitución. */
final readonly class SubstitutionItem
{
    /** @param string $kind `teacher`, `tutor`, `coordinator`, `liaison`, `head`, `position` u `hours` */
    public function __construct(
        public string $kind,
        public string $label,
        public ?TrainingPosition $position = null,
        public ?int $hours = null,
    ) {}
}
