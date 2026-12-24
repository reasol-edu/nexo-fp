<?php
namespace App\Entity;

use App\Repository\WorkerRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Persona de una empresa que puede tutorizar estudiantes. Es de un solo centro: si dos centros trabajan con la misma
 * persona, cada uno tiene su registro y ninguno ve ni cambia los datos del otro.
 */
#[ORM\Entity(repositoryClass: WorkerRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_worker_centre_national_id', columns: ['educational_centre_id', 'national_id_number'])]
class Worker
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    /** Lo fija {@see Company::addWorker()}: es siempre el de sus empresas. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private EducationalCentre $educationalCentre;

    #[ORM\Embedded(class: PersonName::class)]
    private PersonName $name;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 9, max: 20)]
    private string $nationalIdNumber;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Email]
    #[Assert\Length(max: 255)]
    private ?string $workEmail = null;

    #[ORM\Column(length: 50, nullable: true)]
    #[Assert\Length(max: 50)]
    private ?string $workPhoneNumber = null;

    public function __construct(PersonName $name)
    {
        $this->name = $name;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEducationalCentre(): EducationalCentre
    {
        return $this->educationalCentre;
    }

    public function setEducationalCentre(EducationalCentre $educationalCentre): static
    {
        if (isset($this->educationalCentre) && $this->educationalCentre !== $educationalCentre) {
            throw new \LogicException('Un empleado no puede pasar de un centro a otro.');
        }
        $this->educationalCentre = $educationalCentre;

        return $this;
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

    public function getNationalIdNumber(): string
    {
        return $this->nationalIdNumber;
    }

    public function setNationalIdNumber(string $nationalIdNumber): static
    {
        $this->nationalIdNumber = $nationalIdNumber;

        return $this;
    }

    public function getWorkEmail(): ?string
    {
        return $this->workEmail;
    }

    public function setWorkEmail(?string $workEmail): static
    {
        $this->workEmail = $workEmail;

        return $this;
    }

    public function getWorkPhoneNumber(): ?string
    {
        return $this->workPhoneNumber;
    }

    public function setWorkPhoneNumber(?string $workPhoneNumber): static
    {
        $this->workPhoneNumber = $workPhoneNumber;

        return $this;
    }
}
