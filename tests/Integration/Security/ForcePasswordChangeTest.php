<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ForcePasswordChangeTest extends ControllerTestCase
{
    private const string URL = '/cambio-de-contrasena';

    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = (new Teacher(new PersonName('Ana', 'Ruiz')))->setUsername('ana.ruiz')->setForcePasswordChange(true);
        $this->teacher->setPassword($this->hasher()->hashPassword($this->teacher, 'provisional'));
        $this->persist($this->teacher);
    }

    public function testNothingElseCanBeUsedUntilThePasswordIsChanged(): void
    {
        $this->client->loginUser($this->teacher);

        foreach (['/', '/perfil', '/centro', '/estancias'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects(self::URL, null, $url);
        }

        $this->change('provisional', 'caballo pila grapa', 'caballo pila grapa');
        self::assertResponseRedirects('/');

        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();
        $this->em->clear();
        $saved = $this->em->find(Teacher::class, $this->teacher->getId());
        self::assertNotNull($saved);
        self::assertTrue($this->hasher()->isPasswordValid($saved, 'caballo pila grapa'));
    }

    #[DataProvider('rejected')]
    public function testARejectedChangeKeepsTheObligation(string $current, string $new, string $confirm, string $field): void
    {
        $this->client->loginUser($this->teacher);

        $this->change($current, $new, $confirm);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists("#$field.border-red-300");
        $this->client->request('GET', '/perfil');
        self::assertResponseRedirects(self::URL);
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function rejected(): iterable
    {
        yield 'actual incorrecta' => ['otra', 'caballo pila grapa', 'caballo pila grapa', 'current_password'];
        yield 'corta' => ['provisional', 'corta', 'corta', 'new_password'];
        yield 'no coinciden' => ['provisional', 'caballo pila grapa', 'caballo pila', 'new_password_confirm'];
    }

    public function testTheSamePasswordIsNotAccepted(): void
    {
        $this->teacher->setPassword($this->hasher()->hashPassword($this->teacher, 'caballo pila grapa'));
        $this->flush();
        $this->client->loginUser($this->teacher);

        $this->change('caballo pila grapa', 'caballo pila grapa', 'caballo pila grapa');

        self::assertSelectorTextContains('form', 'distinta de la actual');
    }

    public function testItIsPossibleToLogOut(): void
    {
        $this->client->loginUser($this->teacher);
        $this->client->request('GET', self::URL);

        $this->postToFirewall('/logout', 'logout');

        self::assertResponseRedirects('/login');
    }

    public function testExternalAccountsAndImpersonatorsAreNotAffected(): void
    {
        $admin = (new Teacher(new PersonName('Ada', 'Admin')))->setUsername('admin.1')->setAdmin(true);
        $this->persist($admin);
        $this->loginAs($admin);
        $this->postToFirewall('/acceder-como', 'switch_user', ['_switch_user' => 'ana.ruiz']);
        $this->client->request('GET', '/perfil');
        self::assertResponseIsSuccessful();

        $this->client->restart();
        $this->teacher->setExternal(true);
        self::assertFalse($this->teacher->mustChangePassword());
    }

    public function testAnAdministratorDecidesWhetherToForceIt(): void
    {
        $admin = (new Teacher(new PersonName('Ada', 'Admin')))->setUsername('admin.1')->setAdmin(true);
        $this->persist($admin);
        $this->loginAs($admin);

        foreach (['1' => true, '0' => false] as $value => $expected) {
            $crawler = $this->client->request('GET', '/admin/docentes/nuevo');
            self::assertSelectorExists('input[name="force_password_change"][value="1"][checked]');
            $this->client->request('POST', '/admin/docentes/nuevo', [
                '_token' => $crawler->filter('main form [name="_token"]')->attr('value'),
                'first_name' => 'Eva', 'last_name' => 'Gil', 'username' => "eva.$value", 'email' => '', 'password' => 'caballo pila grapa',
                'active' => '1', 'auth_method' => 'password', 'force_password_change' => (string) $value,
            ]);
            self::assertResponseRedirects('/admin/docentes');
            self::assertSame($expected, $this->em->getRepository(Teacher::class)->findOneBy(['username' => "eva.$value"])?->mustChangePassword());
        }
    }

    private function change(string $current, string $new, string $confirm): void
    {
        $token = $this->client->request('GET', self::URL)->filter('[name="_token"]')->attr('value');
        $this->client->request('POST', self::URL, [
            '_token' => $token, 'current_password' => $current, 'new_password' => $new, 'new_password_confirm' => $confirm,
        ]);
    }

    private function hasher(): UserPasswordHasherInterface
    {
        /** @var UserPasswordHasherInterface */
        return self::getContainer()->get(UserPasswordHasherInterface::class);
    }
}
