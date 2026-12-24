<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\PersonName;
use App\Entity\Teacher;
use App\Tests\Integration\ControllerTestCase;

/**
 * «Cerrar sesión» y «Acceder como» son formularios POST con token: un enlace o una imagen de otra web no puede cerrar la
 * sesión de nadie ni hacer que un administrador actúe como otra persona.
 */
final class PostFirewallActionsTest extends ControllerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $admin = (new Teacher(new PersonName('Ada', 'Admin')))->setUsername('admin.1')->setAdmin(true);
        $this->persist($admin, (new Teacher(new PersonName('Ana', 'Ruiz')))->setUsername('ana.ruiz'));
        $this->loginAs($admin);
    }

    public function testLogoutNeedsAPostWithItsToken(): void
    {
        $this->client->request('GET', '/logout');
        self::assertSame('admin.1', $this->currentUser(), 'un enlace no cierra la sesión');

        $this->postToFirewall('/logout', 'logout', withToken: false);
        self::assertSame('admin.1', $this->currentUser(), 'sin token tampoco');

        $this->postToFirewall('/logout', 'logout');
        self::assertResponseRedirects('/login');
        self::assertNull($this->currentUser());
    }

    public function testImpersonationNeedsAPostWithItsToken(): void
    {
        $this->client->request('GET', '/acceder-como?_switch_user=ana.ruiz');
        self::assertResponseStatusCodeSame(405);

        $this->client->request('GET', '/perfil?_switch_user=ana.ruiz');
        self::assertSame('admin.1', $this->currentUser(), 'el parámetro en la dirección ya no hace nada');

        $this->postToFirewall('/acceder-como', 'switch_user', ['_switch_user' => 'ana.ruiz'], withToken: false);
        self::assertSame('admin.1', $this->currentUser());
    }

    public function testAnAdministratorActsAsATeacherAndComesBack(): void
    {
        $this->postToFirewall('/acceder-como', 'switch_user', ['_switch_user' => 'ana.ruiz', '_target_path' => '/']);
        self::assertResponseRedirects('/');
        self::assertSame('ana.ruiz', $this->currentUser());

        $this->postToFirewall('/acceder-como', 'switch_user', ['_switch_user' => '_exit', '_target_path' => '/']);
        self::assertSame('admin.1', $this->currentUser());
    }

    public function testThePagesOfferFormsAndNotLinks(): void
    {
        $this->client->request('GET', '/admin/docentes');

        self::assertSelectorExists('form[action="/logout"][method="post"] input[name="_csrf_token"]');
        self::assertSelectorExists('form[action="/acceder-como"] input[name="_csrf_token"]');
        self::assertSelectorNotExists('a[href^="/logout"], a[href*="_switch_user"]');
    }

    /** El nombre de usuario que muestra la barra lateral, o null si no hay sesión. */
    private function currentUser(): ?string
    {
        $crawler = $this->client->request('GET', '/perfil');
        if (!$this->client->getResponse()->isSuccessful()) {
            return null;
        }

        return preg_match('/@([a-z0-9.]+)/', $crawler->filter('aside')->text(), $m) === 1 ? $m[1] : null;
    }
}
