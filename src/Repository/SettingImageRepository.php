<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CentreSettingValue;
use App\Entity\GlobalSettingValue;
use App\Entity\SettingImage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SettingImage>
 */
class SettingImageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SettingImage::class);
    }

    public function findByHash(string $hash): ?SettingImage
    {
        return $hash === '' ? null : $this->find($hash);
    }

    /** Borra las que ya no usa ningún ajuste, de la plataforma ni de ningún centro. */
    public function deleteUnused(): void
    {
        $this->getEntityManager()->createQuery(\sprintf(
            'DELETE FROM %s i WHERE i.hash NOT IN (SELECT g.value FROM %s g) AND i.hash NOT IN (SELECT c.value FROM %s c)',
            SettingImage::class,
            GlobalSettingValue::class,
            CentreSettingValue::class,
        ))->execute();
    }
}
