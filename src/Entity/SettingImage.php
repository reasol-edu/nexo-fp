<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SettingImageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Una imagen usada por los ajustes de tipo SettingType::Image, cuyo valor es el hash de su contenido. */
#[ORM\Entity(repositoryClass: SettingImageRepository::class)]
class SettingImage
{
    #[ORM\Id]
    #[ORM\Column(length: 64)]
    private string $hash;

    /** @var resource|string */
    #[ORM\Column(type: Types::BLOB)]
    private $content;

    public function __construct(
        string $content,
        #[ORM\Column(length: 20)]
        private string $mimeType,
    ) {
        $this->hash    = hash('sha256', $content);
        $this->content = $content;
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public function getContent(): string
    {
        return \is_resource($this->content) ? (string) stream_get_contents($this->content, -1, 0) : $this->content;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }
}
