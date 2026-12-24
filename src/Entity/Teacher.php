<?php
namespace App\Entity;

use App\Repository\TeacherRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Scheb\TwoFactorBundle\Model\BackupCodeInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TeacherRepository::class)]
class Teacher implements UserInterface, PasswordAuthenticatedUserInterface, TwoFactorInterface, BackupCodeInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Embedded(class: PersonName::class)]
    private PersonName $name;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 180)]
    private string $username;

    #[ORM\Column]
    private bool $admin = false;

    #[ORM\Column(nullable: true)]
    private ?string $password = null;

    /** Debe cambiar la contraseña antes de seguir usando la aplicación. */
    #[ORM\Column(options: ['default' => false])]
    private bool $forcePasswordChange = false;

    /** Secreto (base32) de la verificación en dos pasos; null si no la tiene activada. Ver App\Security\TwoFactor. */
    #[ORM\Column(length: 128, nullable: true)]
    private ?string $totpSecret = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $totpEnabledAt = null;

    /**
     * Hash de cada código de recuperación sin usar. JSONB en PostgreSQL: con JSON, un SELECT DISTINCT de docentes falla.
     *
     * @var list<string>|null
     */
    #[ORM\Column(type: 'json', nullable: true, options: ['jsonb' => true])]
    private ?array $backupCodes = null;

    #[ORM\Column]
    private bool $external = false;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email]
    private ?string $email = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $pendingEmail = null;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $emailVerificationToken = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerificationTokenExpiresAt = null;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $passwordResetToken = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $passwordResetTokenExpiresAt = null;

    /** @var Collection<int, AcademicYear> */
    #[ORM\ManyToMany(targetEntity: AcademicYear::class, mappedBy: 'teachers', fetch: 'EXTRA_LAZY')]
    private Collection $academicYears;

    public function __construct(PersonName $name)
    {
        $this->name   = $name;
        $this->academicYears = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): PersonName
    {
        return $this->name;
    }

    public function setName(PersonName $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->username;
    }

    public function getRoles(): array
    {
        $roles = ['ROLE_TEACHER'];
        if ($this->admin) {
            $roles[] = 'ROLE_ADMIN';
        }

        return $roles;
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function setAdmin(bool $admin): static
    {
        $this->admin = $admin;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(?string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /** Quien entra con Séneca no tiene contraseña que cambiar aquí. */
    public function mustChangePassword(): bool
    {
        return $this->forcePasswordChange && !$this->external;
    }

    public function setForcePasswordChange(bool $forcePasswordChange): static
    {
        $this->forcePasswordChange = $forcePasswordChange;

        return $this;
    }

    public function isTotpAuthenticationEnabled(): bool
    {
        return $this->totpSecret !== null;
    }

    public function getTotpAuthenticationUsername(): string
    {
        return $this->username;
    }

    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        return $this->totpSecret === null ? null : new TotpConfiguration($this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, 30, 6);
    }

    public function getTotpEnabledAt(): ?\DateTimeImmutable
    {
        return $this->totpEnabledAt;
    }

    public function enableTotp(string $secret, \DateTimeImmutable $at): static
    {
        $this->totpSecret    = $secret;
        $this->totpEnabledAt = $at;

        return $this;
    }

    public function disableTotp(): static
    {
        $this->totpSecret    = null;
        $this->totpEnabledAt = null;
        $this->backupCodes   = null;

        return $this;
    }

    /** @param list<string> $codes en claro; se guarda su hash */
    public function setBackupCodes(array $codes): static
    {
        $this->backupCodes = array_map(self::hashBackupCode(...), $codes);

        return $this;
    }

    public function countBackupCodes(): int
    {
        return \count($this->backupCodes ?? []);
    }

    public function isBackupCode(string $code): bool
    {
        return \in_array(self::hashBackupCode($code), $this->backupCodes ?? [], true);
    }

    public function invalidateBackupCode(string $code): void
    {
        $this->backupCodes = array_values(array_diff($this->backupCodes ?? [], [self::hashBackupCode($code)]));
    }

    /** Vale igual escrito con o sin guion y en mayúsculas o minúsculas. */
    private static function hashBackupCode(string $code): string
    {
        return hash('sha256', strtoupper(str_replace(['-', ' '], '', $code)));
    }

    public function eraseCredentials(): void {}

    public function isExternal(): bool
    {
        return $this->external;
    }

    public function setExternal(bool $external): static
    {
        $this->external = $external;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPendingEmail(): ?string
    {
        return $this->pendingEmail;
    }

    public function setPendingEmail(?string $pendingEmail): static
    {
        $this->pendingEmail = $pendingEmail;

        return $this;
    }

    /**
     * Hash con el que se guardan los tokens de los enlaces de un solo uso: quien lea la base de datos o una
     * copia de seguridad no puede usarlos. Son aleatorios de 256 bits, así que basta un hash rápido.
     */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function getEmailVerificationToken(): ?string
    {
        return $this->emailVerificationToken;
    }

    /** Recibe el token que va en el enlace del correo; solo se guarda su hash ({@see self::hashToken()}). */
    public function setEmailVerificationToken(?string $token): static
    {
        $this->emailVerificationToken = $token !== null ? self::hashToken($token) : null;

        return $this;
    }

    public function getEmailVerificationTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->emailVerificationTokenExpiresAt;
    }

    public function setEmailVerificationTokenExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->emailVerificationTokenExpiresAt = $expiresAt;

        return $this;
    }

    public function isEmailVerificationTokenExpired(): bool
    {
        return $this->emailVerificationTokenExpiresAt === null
            || $this->emailVerificationTokenExpiresAt < new \DateTimeImmutable();
    }

    public function getPasswordResetToken(): ?string
    {
        return $this->passwordResetToken;
    }

    /** Recibe el token que va en el enlace del correo; solo se guarda su hash ({@see self::hashToken()}). */
    public function setPasswordResetToken(?string $token): static
    {
        $this->passwordResetToken = $token !== null ? self::hashToken($token) : null;

        return $this;
    }

    public function getPasswordResetTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->passwordResetTokenExpiresAt;
    }

    public function setPasswordResetTokenExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->passwordResetTokenExpiresAt = $expiresAt;

        return $this;
    }

    public function isPasswordResetTokenExpired(): bool
    {
        return $this->passwordResetTokenExpiresAt === null
            || $this->passwordResetTokenExpiresAt < new \DateTimeImmutable();
    }

    /** @return Collection<int, AcademicYear> */
    public function getAcademicYears(): Collection
    {
        return $this->academicYears;
    }

    public function addAcademicYear(AcademicYear $year): static
    {
        if (!$this->academicYears->contains($year)) {
            $this->academicYears->add($year);
            $year->addTeacher($this);
        }

        return $this;
    }

    public function removeAcademicYear(AcademicYear $year): static
    {
        if ($this->academicYears->removeElement($year)) {
            $year->removeTeacher($this);
        }

        return $this;
    }
}
