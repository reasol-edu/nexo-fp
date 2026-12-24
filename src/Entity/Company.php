<?php
namespace App\Entity;

use App\Repository\CompanyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CompanyRepository::class)]
#[ORM\UniqueConstraint(name: 'uq_company_vat_code_centre', columns: ['vat_number', 'centre_code', 'educational_centre_id'])]
class Company
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator('doctrine.uuid_generator')]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $name;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Length(min: 9, max: 50)]
    private string $vatNumber;

    /**
     * Código de centro de 8 dígitos, para distinguir las empresas que comparten CIF (todos los centros educativos
     * de Andalucía tienen el mismo). Cadena vacía = sin código: así la restricción única sobre (CIF, código, centro)
     * sigue funcionando en todos los motores, donde varios NULL no cuentan como repetidos.
     */
    #[ORM\Column(length: 8, options: ['default' => ''])]
    #[Assert\Regex(pattern: '/^\d{8}$/', message: 'El código de centro debe tener 8 dígitos.')]
    private string $centreCode = '';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $city;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $exceptionalCircumstances = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $contactInformation = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $representativeFirstName = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $representativeLastName = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $representativeNationalId = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $representativeRole = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private EducationalCentre $educationalCentre;

    /** @var Collection<int, Teacher> */
    #[ORM\ManyToMany(targetEntity: Teacher::class, fetch: 'EXTRA_LAZY')]
    #[ORM\JoinTable(name: 'company_liaisons')]
    private Collection $liaisons;

    /** @var Collection<int, Worker> */
    #[ORM\ManyToMany(targetEntity: Worker::class, fetch: 'EXTRA_LAZY')]
    #[ORM\JoinTable(name: 'company_workers')]
    private Collection $workers;

    public function __construct()
    {
        $this->liaisons = new ArrayCollection();
        $this->workers  = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getVatNumber(): string
    {
        return $this->vatNumber;
    }

    public function setVatNumber(string $vatNumber): static
    {
        $this->vatNumber = $vatNumber;

        return $this;
    }

    public function getCentreCode(): string
    {
        return $this->centreCode;
    }

    public function setCentreCode(string $centreCode): static
    {
        $this->centreCode = $centreCode;

        return $this;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function setCity(string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getExceptionalCircumstances(): ?string
    {
        return $this->exceptionalCircumstances;
    }

    public function setExceptionalCircumstances(?string $exceptionalCircumstances): static
    {
        $this->exceptionalCircumstances = $exceptionalCircumstances;

        return $this;
    }

    public function getContactInformation(): ?string
    {
        return $this->contactInformation;
    }

    public function setContactInformation(?string $contactInformation): static
    {
        $this->contactInformation = $contactInformation;

        return $this;
    }

    public function getRepresentativeFirstName(): ?string
    {
        return $this->representativeFirstName;
    }

    public function setRepresentativeFirstName(?string $representativeFirstName): static
    {
        $this->representativeFirstName = $representativeFirstName;

        return $this;
    }

    public function getRepresentativeLastName(): ?string
    {
        return $this->representativeLastName;
    }

    public function setRepresentativeLastName(?string $representativeLastName): static
    {
        $this->representativeLastName = $representativeLastName;

        return $this;
    }

    public function getRepresentativeNationalId(): ?string
    {
        return $this->representativeNationalId;
    }

    public function setRepresentativeNationalId(?string $representativeNationalId): static
    {
        $this->representativeNationalId = $representativeNationalId;

        return $this;
    }

    public function getRepresentativeRole(): ?string
    {
        return $this->representativeRole;
    }

    public function setRepresentativeRole(?string $representativeRole): static
    {
        $this->representativeRole = $representativeRole;

        return $this;
    }

    public function getEducationalCentre(): EducationalCentre
    {
        return $this->educationalCentre;
    }

    public function setEducationalCentre(EducationalCentre $educationalCentre): static
    {
        $this->educationalCentre = $educationalCentre;

        return $this;
    }

    /**
     * @return Collection<int, Teacher>
     */
    public function getLiaisons(): Collection
    {
        return $this->liaisons;
    }

    public function addLiaison(Teacher $liaison): static
    {
        if (!$this->liaisons->contains($liaison)) {
            $this->liaisons->add($liaison);
        }

        return $this;
    }

    public function removeLiaison(Teacher $liaison): static
    {
        $this->liaisons->removeElement($liaison);

        return $this;
    }

    /**
     * @return Collection<int, Worker>
     */
    public function getWorkers(): Collection
    {
        return $this->workers;
    }

    /** El empleado queda en el centro de la empresa; uno de otro centro no se puede vincular. */
    public function addWorker(Worker $worker): static
    {
        $worker->setEducationalCentre($this->educationalCentre);
        if (!$this->workers->contains($worker)) {
            $this->workers->add($worker);
        }

        return $this;
    }

    public function removeWorker(Worker $worker): static
    {
        $this->workers->removeElement($worker);

        return $this;
    }
}
