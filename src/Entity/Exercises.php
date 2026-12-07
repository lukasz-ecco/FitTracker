<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Repository\ExercisesRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: ExercisesRepository::class)]
#[ORM\Index(name: 'idx_exercises_normalized_name', 
columns: ['normalized_name'])]
#[ORM\HasLifecycleCallbacks]
class Exercises
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['exercise:read', 'workout:read:full'])]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Groups(['exercise:read', 'workout:read:full'])]
    private ?string $name = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $normalizedName = null;

    #[ORM\Column]
    #[Groups(['exercise:read', 'workout:read:full'])]
    private ?int $difficulty = null;

    #[ORM\Column(length: 150)]
    #[Groups(['exercise:read', 'workout:read:full'])]
    private ?string $type = null;

    #[ORM\Column(length: 512, nullable: true)]
    #[Groups(['exercise:read', 'workout:read:full'])]
    private ?string $gifUrl = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['exercise:read', 'workout:read:full'])]
    private ?string $description = null;

    #[ORM\Column(length: 100, nullable: true, unique: true)]
    private ?string $externalId = null;

    /**
     * @var Collection<int, ExerciseMuscle>
     */
    #[ORM\OneToMany(targetEntity: ExerciseMuscle::class, mappedBy: 'Exercise', cascade: ['persist'], orphanRemoval: true)]
    private Collection $exerciseMuscles;

    /**
     * @var Collection<int, ExerciseSupportedGoal>
     */
    #[ORM\OneToMany(targetEntity: ExerciseSupportedGoal::class, mappedBy: 'exercise', cascade: ['persist'], orphanRemoval: true)]
    private Collection $supportedGoals;

    public function __construct()
    {
        $this->exerciseMuscles = new ArrayCollection();
        $this->supportedGoals = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function updateNormalizedName(): void
    {
        if ($this->name !== null) {
            $this->normalizedName = \App\Service\Search\PolishStemmer::removePolishDiacritics(mb_strtolower($this->name));
        }
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        $this->normalizedName = \App\Service\Search\PolishStemmer::removePolishDiacritics(mb_strtolower($name));

        return $this;
    }

    public function getNormalizedName(): ?string
    {
        return $this->normalizedName;
    }

    public function setNormalizedName(?string $normalizedName): static
    {
        $this->normalizedName = $normalizedName;

        return $this;
    }

    public function getDifficulty(): ?int
    {
        return $this->difficulty;
    }

    public function setDifficulty(int $difficulty): static
    {
        $this->difficulty = $difficulty;

        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getGifUrl(): ?string
    {
        return $this->gifUrl;
    }

    public function setGifUrl(?string $gifUrl): static
    {
        $this->gifUrl = $gifUrl;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function setExternalId(?string $externalId): static
    {
        $this->externalId = $externalId;

        return $this;
    }

    /**
     * @return Collection<int, ExerciseMuscle>
     */
    public function getExerciseMuscles(): Collection
    {
        return $this->exerciseMuscles;
    }

    public function addExerciseMuscle(ExerciseMuscle $exerciseMuscle): static
    {
        if (!$this->exerciseMuscles->contains($exerciseMuscle)) {
            $this->exerciseMuscles->add($exerciseMuscle);
            $exerciseMuscle->setExercise($this);
        }

        return $this;
    }

    public function removeExerciseMuscle(ExerciseMuscle $exerciseMuscle): static
    {
        if ($this->exerciseMuscles->removeElement($exerciseMuscle)) {
            // set the owning side to null (unless already changed)
            if ($exerciseMuscle->getExercise() === $this) {
                $exerciseMuscle->setExercise(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, ExerciseSupportedGoal>
     */
    public function getSupportedGoals(): Collection
    {
        return $this->supportedGoals;
    }

    public function addSupportedGoal(ExerciseSupportedGoal $supportedGoal): static
    {
        if (!$this->supportedGoals->contains($supportedGoal)) {
            $this->supportedGoals->add($supportedGoal);
            $supportedGoal->setExercise($this);
        }

        return $this;
    }

    public function removeSupportedGoal(ExerciseSupportedGoal $supportedGoal): static
    {
        if ($this->supportedGoals->removeElement($supportedGoal)) {
            // set the owning side to null (unless already changed)
            if ($supportedGoal->getExercise() === $this) {
                $supportedGoal->setExercise(null);
            }
        }

        return $this;
    }
}
