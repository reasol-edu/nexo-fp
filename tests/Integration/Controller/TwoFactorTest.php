<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Command\TwoFactorResetCommand;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\PersonName;
use App\Entity\SettingDefinition;
use App\Entity\Teacher;
use App\Security\TwoFactor\TwoFactorPolicy;
use App\Service\AppSettings;
use App\Tests\Integration\ControllerTestCase;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** Con el formulario de acceso de verdad: loginUser() se saltaría el segundo paso. */
final class TwoFactorTest extends ControllerTestCase
{
    private const string SECRET   = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
    private const string PASSWORD = 'una frase bastante larga';
    private const string PAGE     = '/perfil/verificacion-en-dos-pasos';

    protected function setUp(): void
    {
        parent::setUp();
        // Los intentos y los códigos ya usados viven en disco: no deben pasar de una prueba a otra.
        foreach (['cache.rate_limiter', 'cache.app'] as $id) {
            $pool = self::getContainer()->get($id);
            \assert($pool instanceof CacheItemPoolInterface);
            $pool->clear();
        }
    }

    private function turnOn(string ...$keys): void
    {
        foreach ($keys as $key) {
            $definition = $this->em->getRepository(SettingDefinition::class)->findOneBy(['key' => $key]);
            self::assertNotNull($definition);
            $this->persist((new GlobalSettingValue())->setDefinition($definition)->setValue('true'));
        }
        $settings = self::getContainer()->get(AppSettings::class);
        \assert($settings instanceof AppSettings);
        $settings->invalidate();
    }

    private function teacher(string $username, bool $enrolled = true, bool $admin = false): Teacher
    {
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        \assert($hasher instanceof UserPasswordHasherInterface);

        $teacher = (new Teacher(new PersonName('Ana', 'Ruiz')))->setUsername($username)->setAdmin($admin);
        $teacher->setPassword($hasher->hashPassword($teacher, self::PASSWORD));
        if ($enrolled) {
            $teacher->enableTotp(self::SECRET, new \DateTimeImmutable('2026-12-01'))->setBackupCodes(['ABCD-EFGH']);
        }
        $this->persist($teacher);

        return $teacher;
    }

    private function login(string $username): void
    {
        $crawler = $this->client->request('GET', '/login');
        $this->client->submit($crawler->filter('form')->form(), ['_username' => $username, '_password' => self::PASSWORD]);
    }

    private function sendCode(string $code): void
    {
        $crawler = $this->client->request('GET', '/2fa');
        $this->client->submit($crawler->filter('[data-testid="two-factor-form"]')->form(), ['_auth_code' => $code]);
    }

    private static function currentCode(string $secret = self::SECRET): string
    {
        \assert($secret !== '');

        return TOTP::createFromSecret($secret)->now();
    }

    private function reload(Teacher $teacher): Teacher
    {
        $this->em->clear();

        return $this->em->find(Teacher::class, $teacher->getId()) ?? throw new \LogicException('El docente ya no existe.');
    }

    public function testWhileItIsOffNobodyIsAskedForACode(): void
    {
        $this->teacher('a.ruiz');
        $this->login('a.ruiz');

        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-testid="profile-two-factor"]');
    }

    public function testNothingIsReachableUntilTheCodeIsGiven(): void
    {
        $this->turnOn(TwoFactorPolicy::AVAILABLE);
        $this->teacher('jefa', admin: true)->setForcePasswordChange(true);
        $this->flush();
        $this->login('jefa');

        foreach (['/', '/perfil', self::PAGE, '/admin/docentes', '/cambio-de-contrasena', '/centro'] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseRedirects('/2fa', null, $path);
        }

        $this->sendCode('000000');
        $this->client->followRedirect();
        self::assertSelectorExists('[data-testid="two-factor-error"]');

        $this->sendCode(self::currentCode());
        $this->client->request('GET', '/admin/docentes');
        self::assertResponseRedirects('/cambio-de-contrasena', null, 'el cambio de contraseña pendiente viene después');
    }

    public function testTheSecondStepCanBeAbandoned(): void
    {
        $this->turnOn(TwoFactorPolicy::AVAILABLE);
        $this->teacher('a.ruiz');
        $this->login('a.ruiz');
        $this->client->request('GET', '/2fa');

        $this->postToFirewall('/logout', 'logout');
        $this->client->request('GET', '/perfil');
        self::assertResponseRedirects('/login');
    }

    public function testACodeWorksOnlyOnce(): void
    {
        $this->turnOn(TwoFactorPolicy::AVAILABLE);
        $this->teacher('a.ruiz');
        $code = self::currentCode();
        $this->login('a.ruiz');
        $this->sendCode($code);
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();

        $this->client->getCookieJar()->clear();
        $this->login('a.ruiz');
        $this->sendCode($code);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-testid="two-factor-error"]', 'ya se ha usado');
    }

    public function testARecoveryCodeLetsInOnce(): void
    {
        $this->turnOn(TwoFactorPolicy::AVAILABLE);
        $teacher = $this->teacher('a.ruiz');
        $this->login('a.ruiz');
        $this->sendCode('abcd efgh');
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->reload($teacher)->countBackupCodes());
    }

    public function testFiveWrongCodesStopTheGuessing(): void
    {
        $this->turnOn(TwoFactorPolicy::AVAILABLE);
        $this->teacher('a.ruiz');
        $this->login('a.ruiz');
        for ($i = 0; $i < 5; ++$i) {
            $this->sendCode('000000');
        }
        $this->sendCode(self::currentCode());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-testid="two-factor-error"]', 'Demasiados');
    }

    public function testATeacherTurnsItOnAndOff(): void
    {
        $this->turnOn(TwoFactorPolicy::AVAILABLE);
        $teacher = $this->teacher('a.ruiz', enrolled: false);
        $this->login('a.ruiz');
        $this->client->request('GET', '/perfil');
        self::assertSelectorExists('[data-testid="profile-two-factor"]');

        $crawler = $this->client->request('GET', self::PAGE);
        self::assertSelectorExists('[data-testid="two-factor-qr"] svg');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $secret = str_replace(' ', '', $crawler->filter('[data-testid="two-factor-secret"]')->text());
        $enable = $crawler->filter('[data-testid="two-factor-enable"]')->form();

        $this->client->submit($enable, ['code' => self::currentCode($secret), 'password' => 'otra']);
        self::assertSelectorTextContains('[data-testid="two-factor-error"]', 'contraseña');
        $this->client->submit($enable, ['code' => '000000', 'password' => self::PASSWORD]);
        self::assertSelectorTextContains('[data-testid="two-factor-error"]', 'código');
        self::assertFalse($this->reload($teacher)->isTotpAuthenticationEnabled());

        $crawler = $this->client->submit($enable, ['code' => self::currentCode($secret), 'password' => self::PASSWORD]);
        $codes   = $crawler->filter('[data-testid="two-factor-codes"] li')->each(static fn ($li): string => $li->text());
        self::assertCount(10, array_unique($codes));
        self::assertTrue($this->reload($teacher)->isTotpAuthenticationEnabled());

        $disable = $crawler->filter('[data-testid="two-factor-disable"]')->form();
        $this->client->submit($disable, ['code' => '000000']);
        self::assertResponseStatusCodeSame(422);
        $this->client->submit($disable, ['code' => $codes[0]]);
        self::assertResponseRedirects(self::PAGE);
        self::assertFalse($this->reload($teacher)->isTotpAuthenticationEnabled());
    }

    /** @return iterable<string, array{bool}> */
    public static function administrators(): iterable
    {
        yield 'de la plataforma' => [true];
        yield 'de un centro' => [false];
    }

    #[DataProvider('administrators')]
    public function testAnAdministratorIsTakenToSetItUpWhenItIsRequired(bool $global): void
    {
        $this->turnOn(TwoFactorPolicy::AVAILABLE, TwoFactorPolicy::REQUIRED_ADMINS);
        $teacher = $this->teacher('jefa', enrolled: false, admin: $global);
        if (!$global) {
            $this->persist((new EducationalCentre())->setCode('41000001')->setName('IES Prueba')->setCity('Sevilla')->addAdmin($teacher));
        }
        $this->login('jefa');

        $this->client->request('GET', '/');
        self::assertResponseRedirects(self::PAGE);
        $crawler = $this->client->followRedirect();
        self::assertSelectorExists('[data-testid="two-factor-required"]');

        $secret = str_replace(' ', '', $crawler->filter('[data-testid="two-factor-secret"]')->text());
        $this->client->submit(
            $crawler->filter('[data-testid="two-factor-enable"]')->form(),
            ['code' => self::currentCode($secret), 'password' => self::PASSWORD],
        );
        self::assertSelectorNotExists('[data-testid="two-factor-disable"]', 'obligatoria: no se puede desactivar');
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();
    }

    public function testOtherTeachersAreNotForced(): void
    {
        $this->turnOn(TwoFactorPolicy::AVAILABLE, TwoFactorPolicy::REQUIRED_ADMINS);
        $this->teacher('a.ruiz', enrolled: false);
        $this->login('a.ruiz');
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();
    }

    public function testWhoImpersonatesCannotTouchIt(): void
    {
        $this->turnOn(TwoFactorPolicy::AVAILABLE);
        $this->teacher('a.ruiz', enrolled: false);
        $this->teacher('jefa', enrolled: false, admin: true);
        $this->login('jefa');
        $this->postToFirewall('/acceder-como', 'switch_user', ['_switch_user' => 'a.ruiz']);

        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-testid="profile-two-factor"]');
        $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnAdministratorResetsIt(): void
    {
        $teacher = $this->teacher('a.ruiz');
        $this->loginAs($this->teacher('jefa', enrolled: false, admin: true));

        $crawler = $this->client->request('GET', '/admin/docentes/' . $teacher->getId()->toRfc4122());
        $this->client->submit($crawler->filter('[data-testid="teacher-two-factor"] form')->form());
        self::assertResponseRedirects();
        self::assertFalse($this->reload($teacher)->isTotpAuthenticationEnabled());
    }

    public function testTheConsoleCommandResetsIt(): void
    {
        $teacher = $this->teacher('jefa', admin: true);
        $command = self::getContainer()->get(TwoFactorResetCommand::class);
        \assert($command instanceof TwoFactorResetCommand);
        $tester = new CommandTester($command);

        self::assertSame(1, $tester->execute(['username' => 'nadie']));
        self::assertSame(0, $tester->execute(['username' => 'jefa']));
        self::assertFalse($this->reload($teacher)->isTotpAuthenticationEnabled());
    }
}
