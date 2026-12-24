<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\Teacher;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use Psr\Clock\ClockInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Alta de la verificación en dos pasos. El código QR se dibuja aquí (ningún servicio externo ve el secreto), y el secreto solo
 * se guarda cuando un primer código demuestra que el móvil lo tiene. De los códigos de recuperación se guarda el hash.
 */
final class TwoFactorEnrolment
{
    private const int BACKUP_CODES = 10;

    /** Desfase admitido del reloj del móvil, en segundos: el mismo que en config/packages/scheb_2fa.yaml. */
    private const int LEEWAY = 20;

    /** Sin 0/O ni 1/I/L, que se confunden al copiarlos a mano. */
    private const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly TotpAuthenticatorInterface $totp,
        private readonly ClockInterface $clock,
        #[Autowire('%app.name%')]
        private readonly string $issuer,
    ) {}

    /** 160 bits (RFC 4226): 32 caracteres, por si hay que teclearlo. */
    public function newSecret(): string
    {
        return Base32::encodeUpperUnpadded(random_bytes(20));
    }

    /** @return string un elemento `<svg>` */
    public function qrCode(Teacher $teacher, string $secret): string
    {
        if ($secret === '' || $teacher->getUsername() === '' || $this->issuer === '') {
            throw new \LogicException('Hacen falta un secreto, un nombre de usuario y el nombre de la aplicación.');
        }
        $totp = TOTP::createFromSecret($secret);
        $totp->setLabel($teacher->getUsername());
        $totp->setIssuer($this->issuer);

        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd())))->writeString($totp->getProvisioningUri());

        return (string) strstr($svg, '<svg');
    }

    /** ¿Es el código que muestra ahora el móvil para un secreto que aún no se ha guardado? */
    public function verifyNew(string $secret, string $code): bool
    {
        $code = (string) preg_replace('/\D/', '', $code);

        return $secret !== '' && $code !== ''
            && TOTP::createFromSecret($secret)->verify($code, max(0, $this->clock->now()->getTimestamp()), self::LEEWAY);
    }

    /** ¿Tiene el móvil, o al menos un código de recuperación? Este se gasta. */
    public function verifyCurrent(Teacher $teacher, string $code): bool
    {
        if ($teacher->isTotpAuthenticationEnabled() && $this->totp->checkCode($teacher, $code)) {
            return true;
        }
        if (!$teacher->isBackupCode($code)) {
            return false;
        }
        $teacher->invalidateBackupCode($code);

        return true;
    }

    /** @return list<string> los códigos de recuperación, para mostrarlos esta única vez */
    public function enable(Teacher $teacher, string $secret): array
    {
        $teacher->enableTotp($secret, $this->clock->now());

        return $this->renewBackupCodes($teacher);
    }

    /** @return list<string> un juego nuevo, para mostrarlo esta única vez; los anteriores dejan de valer */
    public function renewBackupCodes(Teacher $teacher): array
    {
        $codes = [];
        for ($i = 0; $i < self::BACKUP_CODES; ++$i) {
            $code = '';
            for ($c = 0; $c < 8; ++$c) {
                $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
            }
            $codes[] = substr($code, 0, 4) . '-' . substr($code, 4);
        }
        $teacher->setBackupCodes($codes);

        return $codes;
    }
}
