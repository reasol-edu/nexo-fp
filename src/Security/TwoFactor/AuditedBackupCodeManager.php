<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\Teacher;
use App\Service\ActivityLogService;
use Scheb\TwoFactorBundle\Security\TwoFactor\Backup\BackupCodeManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/** Anota en el registro de actividad cada entrada con un código de recuperación: puede que los tenga otra persona. */
#[AsDecorator('scheb_two_factor.default_backup_code_manager')]
final class AuditedBackupCodeManager implements BackupCodeManagerInterface
{
    public function __construct(
        #[AutowireDecorated]
        private readonly BackupCodeManagerInterface $inner,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function isBackupCode(object $user, string $code): bool
    {
        return $this->inner->isBackupCode($user, $code);
    }

    public function invalidateBackupCode(object $user, string $code): void
    {
        $this->inner->invalidateBackupCode($user, $code);
        if ($user instanceof Teacher) {
            $this->activityLog->log('two_factor.backup_code_used', ['left' => $user->countBackupCodes()]);
        }
    }
}
