<?php

namespace App\Entity;

use App\Enum\ProgressionType;
use App\Repository\TrainingPlanProgressionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

#[ORM\Entity(repositoryClass: TrainingPlanProgressionRepository::class)]
#[ORM\Table(name: 'training_plan_progression')]
class TrainingPlanProgression
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['plan:read:full', 'progression:read', 'workout:read:full'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: TrainingPlan::class, inversedBy: 'progressions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?TrainingPlan $trainingPlan = null;

    #[ORM\OneToOne(targetEntity: TrainingPlanDayExercise::class, inversedBy: 'progression')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?TrainingPlanDayExercise $planDayExercise = null;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: ProgressionType::class)]
    #[Groups(['plan:read:full', 'progression:read', 'workout:read:full'])]
    private ProgressionType $progressionType = ProgressionType::WEIGHT;

    #[ORM\Column(type: Types::FLOAT)]
    #[Groups(['plan:read:full', 'progression:read', 'workout:read:full'])]
    private float $stepValue = 2.5;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 2])]
    #[Groups(['plan:read:full', 'progression:read', 'workout:read:full'])]
    private int $intervalWeeks = 2;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    #[Groups(['plan:read:full', 'progression:read', 'workout:read:full'])]
    private bool $autoApply = false;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    #[Groups(['plan:read:full', 'progression:read', 'workout:read:full'])]
    private bool $isActive = true;

    #[ORM\Column]
    #[Groups(['plan:read:full', 'progression:read'])]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['plan:read:full', 'progression:read', 'workout:read:full'])]
    private ?\DateTimeImmutable $lastAppliedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrainingPlan(): ?TrainingPlan
    {
        return $this->trainingPlan;
    }

    public function setTrainingPlan(?TrainingPlan $trainingPlan): static
    {
        $this->trainingPlan = $trainingPlan;
        return $this;
    }

    public function getPlanDayExercise(): ?TrainingPlanDayExercise
    {
        return $this->planDayExercise;
    }

    public function setPlanDayExercise(?TrainingPlanDayExercise $planDayExercise): static
    {
        $this->planDayExercise = $planDayExercise;
        return $this;
    }

    public function getProgressionType(): ProgressionType
    {
        return $this->progressionType;
    }

    public function setProgressionType(ProgressionType $progressionType): static
    {
        $this->progressionType = $progressionType;
        return $this;
    }

    public function getStepValue(): float
    {
        return $this->stepValue;
    }

    public function setStepValue(float $stepValue): static
    {
        $this->stepValue = $stepValue;
        return $this;
    }

    public function getIntervalWeeks(): int
    {
        return $this->intervalWeeks;
    }

    public function setIntervalWeeks(int $intervalWeeks): static
    {
        $this->intervalWeeks = max(1, $intervalWeeks);
        return $this;
    }

    public function isAutoApply(): bool
    {
        return $this->autoApply;
    }

    public function setAutoApply(bool $autoApply): static
    {
        $this->autoApply = $autoApply;
        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastAppliedAt(): ?\DateTimeImmutable
    {
        return $this->lastAppliedAt;
    }

    public function setLastAppliedAt(?\DateTimeImmutable $lastAppliedAt): static
    {
        $this->lastAppliedAt = $lastAppliedAt;
        return $this;
    }
}
