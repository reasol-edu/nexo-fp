<?php

declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\AcademicYear;
use App\Entity\EducationalCentre;
use App\Entity\GlobalSettingValue;
use App\Entity\PersonName;
use App\Entity\SettingDefinition;
use App\Entity\Teacher;
use App\Entity\TeacherSettingValue;
use App\Service\AppSettingsInterface;
use App\Tests\Integration\ControllerTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

final class ThemeTest extends ControllerTestCase
{
    use InteractsWithLiveComponents;

    private function theme(string $path): ?string
    {
        return $this->client->request('GET', $path)->filter('html')->attr('data-theme');
    }

    public function testEachTeacherChoosesTheirsAndThePlatformSetsTheRest(): void
    {
        $definition = $this->em->getRepository(SettingDefinition::class)->findOneBy(['key' => 'display.theme']);
        self::assertNotNull($definition);
        $teacher = (new Teacher(new PersonName('Ana', 'Ruiz')))->setUsername('a.ruiz')->setAdmin(true);
        $centre = (new EducationalCentre())->setCode('23000001')->setName('IES Prueba')->setCity('Linares');
        $year   = (new AcademicYear())->setName('2026-2027')->setEducationalCentre($centre);
        $this->persist($teacher, $centre, $year);
        $centre->setActiveAcademicYear($year);
        $this->flush();

        self::assertSame('system', $this->theme('/login'));

        $this->persist((new GlobalSettingValue())->setDefinition($definition)->setValue('dark'));
        self::getContainer()->get(AppSettingsInterface::class)->invalidate();
        self::assertSame('dark', $this->theme('/login'));

        $this->loginAs($teacher, $centre);
        self::assertSame('dark', $this->theme('/perfil'));

        $component = $this->createLiveComponent('SettingsComponent', ['scope' => 'teacher'], $this->client);
        $component->call('save', ['key' => 'display.theme', 'value' => 'fucsia']);
        self::assertSame([], $this->em->getRepository(TeacherSettingValue::class)->findAll(), 'solo valen las opciones de la lista');

        $component->call('save', ['key' => 'display.theme', 'value' => 'light']);
        self::assertSame('light', $this->theme('/perfil'));
    }
}
