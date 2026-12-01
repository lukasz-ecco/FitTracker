<?php

namespace App\Service\TrainingPlan\Progression;

use App\Entity\TrainingPlan;
use App\Entity\TrainingPlanDayExercise;
use App\Entity\TrainingPlanProgression;
use App\Entity\User;
use App\Entity\Workout;
use App\Enum\ProgressionType;
use App\Repository\TrainingPlanProgressionRepository;
use App\Repository\WorkoutRepository;
use Doctrine\ORM\EntityManagerInterface;

class TrainingPlanProgressionService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TrainingPlanProgressionRepository $progressionRepository,
        private readonly WorkoutRepository $workoutRepository
    ) {
    }

    /**
     * Zwraca lub tworzy/aktualizuje regułę progresji dla ćwiczenia w dniu planu.
     *
     * @param array{
     *     progressionType?: string,
     *     stepValue?: float|int,
     *     intervalWeeks?: int,
     *     autoApply?: bool,
     *     isActive?: bool
     * } $data
     */
    public function saveProgression(TrainingPlanDayExercise $exercise, array $data): TrainingPlanProgression
    {
        $progression = $exercise->getProgression();
        if (!$progression) {
            $progression = new TrainingPlanProgression();
            $progression->setPlanDayExercise($exercise);
            $plan = $exercise->getPlanDay()?->getTrainingPlan();
            if (!$plan) {
                throw new \InvalidArgumentException('Ćwiczenie nie jest powiązane z planem treningowym.');
            }
            $progression->setTrainingPlan($plan);
            $exercise->setProgression($progression);
            $this->entityManager->persist($progression);
        }

        if (isset($data['progressionType'])) {
            $type = ProgressionType::tryFrom((string) $data['progressionType']) ?? ProgressionType::WEIGHT;
            $progression->setProgressionType($type);
        }

        if (isset($data['stepValue'])) {
            $progression->setStepValue((float) $data['stepValue']);
        }

        if (isset($data['intervalWeeks'])) {
            $progression->setIntervalWeeks((int) $data['intervalWeeks']);
        }

        if (isset($data['autoApply'])) {
            $progression->setAutoApply((bool) $data['autoApply']);
        }

        if (isset($data['isActive'])) {
            $progression->setIsActive((bool) $data['isActive']);
        }

        $this->entityManager->flush();

        return $progression;
    }

    /**
     * Usuwa regułę progresji dla danego ćwiczenia.
     */
    public function removeProgression(TrainingPlanDayExercise $exercise): void
    {
        $progression = $exercise->getProgression();
        if ($progression) {
            $exercise->setProgression(null);
            $this->entityManager->remove($progression);
            $this->entityManager->flush();
        }
    }

    /**
     * Analizuje, czy dla danego ćwiczenia nadszedł czas na progresję.
     *
     * @return array{
     *     hasProgression: bool,
     *     isDue: bool,
     *     type: ?string,
     *     stepValue: ?float,
     *     intervalWeeks: ?int,
     *     autoApply: bool,
     *     reason: ?string,
     *     suggestedWeightAddition: float,
     *     suggestedRepsAddition: int
     * }
     */
    public function evaluateExerciseProgression(
        TrainingPlanDayExercise $exercise,
        User $user,
        ?\DateTimeInterface $referenceDate = null
    ): array {
        $progression = $exercise->getProgression();
        if (!$progression || !$progression->isActive()) {
            return [
                'hasProgression' => false,
                'isDue' => false,
                'type' => null,
                'stepValue' => null,
                'intervalWeeks' => null,
                'autoApply' => false,
                'reason' => null,
                'suggestedWeightAddition' => 0.0,
                'suggestedRepsAddition' => 0,
            ];
        }

        $refDate = $referenceDate ?? new \DateTimeImmutable();
        $plan = $exercise->getPlanDay()?->getTrainingPlan();
        $planStartDate = $plan?->getCreatedAt() ?? new \DateTimeImmutable('-1 month');

        // Baza porównania: data ostatnio zaaplikowanej progresji LUB data utworzenia planu
        $lastAppliedOrStart = $progression->getLastAppliedAt() ?? $progression->getCreatedAt() ?? $planStartDate;
        $intervalWeeks = max(1, $progression->getIntervalWeeks());

        // Sprawdzamy ile ukończonych sesji tego ćwiczenia odbyło się w okresie
        $diffDays = (int) $refDate->diff($lastAppliedOrStart)->format('%a');
        $weeksPassed = $diffDays / 7.0;

        $isDue = $weeksPassed >= $intervalWeeks;
        $step = $progression->getStepValue();
        $type = $progression->getProgressionType();

        $reason = $isDue
            ? sprintf(
                'Minął interwał %d %s – sugerowana progresja: +%s %s',
                $intervalWeeks,
                $intervalWeeks === 1 ? 'tydzień' : ($intervalWeeks < 5 ? 'tygodnie' : 'tygodni'),
                $type === ProgressionType::WEIGHT ? number_format($step, 1, '.', '') : (int) $step,
                $type === ProgressionType::WEIGHT ? 'kg' : 'powt.'
            )
            : null;

        return [
            'hasProgression' => true,
            'isDue' => $isDue,
            'type' => $type->value,
            'stepValue' => $step,
            'intervalWeeks' => $intervalWeeks,
            'autoApply' => $progression->isAutoApply(),
            'reason' => $reason,
            'suggestedWeightAddition' => ($isDue && $type === ProgressionType::WEIGHT) ? $step : 0.0,
            'suggestedRepsAddition' => ($isDue && $type === ProgressionType::REPS) ? (int) $step : 0,
        ];
    }

    /**
     * Bezpośrednio aktualizuje ciężar lub powtórzenia w seriach planu treningowego.
     *
     * @return array{
     *     exerciseId: ?int,
     *     exerciseName: ?string,
     *     type: string,
     *     stepValue: float,
     *     updatedSets: array<int, array<string, mixed>>
     * }
     */
    public function applyProgressionToPlanExercise(TrainingPlanDayExercise $exercise): array
    {
        $progression = $exercise->getProgression();
        if (!$progression || !$progression->isActive()) {
            throw new \InvalidArgumentException('Ćwiczenie nie posiada aktywnej progresji.');
        }

        $step = $progression->getStepValue();
        $type = $progression->getProgressionType();
        $updatedSets = [];

        foreach ($exercise->getSets() as $set) {
            $oldWeight = $set->getWeight();
            $oldReps = $set->getReps();

            if ($type === ProgressionType::WEIGHT && $oldWeight !== null) {
                $set->setWeight($oldWeight + $step);
            } elseif ($type === ProgressionType::REPS && $oldReps !== null) {
                $set->setReps($oldReps + (int) $step);
            }

            $updatedSets[] = [
                'setNumber' => $set->getSetNumber(),
                'oldWeight' => $oldWeight,
                'newWeight' => $set->getWeight(),
                'oldReps' => $oldReps,
                'newReps' => $set->getReps(),
            ];
        }

        $progression->setLastAppliedAt(new \DateTimeImmutable());
        $this->entityManager->flush();

        return [
            'exerciseId' => $exercise->getId(),
            'exerciseName' => $exercise->getExercise()?->getName(),
            'type' => $type->value,
            'stepValue' => $step,
            'updatedSets' => $updatedSets,
        ];
    }

    /**
     * Przetwarza progresję po zakończeniu treningu (status = COMPLETED).
     * Jeśli reguła ma autoApply = true, automatycznie zwiększa ciężar/powtórzenia
     * bezpośrednio w seriach planu treningowego!
     *
     * @return array{
     *     applied: array<int, array<string, mixed>>,
     *     suggested: array<int, array<string, mixed>>
     * }
     */
    public function processWorkoutCompletion(Workout $workout): array
    {
        $planDay = $workout->getPlanDay();
        if (!$planDay && $workout->getTrainingPlan() && $workout->getDayNumber()) {
            foreach ($workout->getTrainingPlan()->getDays() as $d) {
                if ($d->getDayNumber() === $workout->getDayNumber()) {
                    $planDay = $d;
                    break;
                }
            }
        }

        if (!$planDay) {
            return ['applied' => [], 'suggested' => []];
        }

        $applied = [];
        $suggested = [];
        $user = $workout->getUser();

        foreach ($planDay->getExercises() as $planExercise) {
            $progression = $planExercise->getProgression();
            if (!$progression || !$progression->isActive()) {
                continue;
            }

            $eval = $this->evaluateExerciseProgression($planExercise, $user, $workout->getDate());
            if ($eval['isDue']) {
                if ($progression->isAutoApply()) {
                    $applied[] = $this->applyProgressionToPlanExercise($planExercise);
                } else {
                    $suggested[] = [
                        'planExerciseId' => $planExercise->getId(),
                        'exerciseName' => $planExercise->getExercise()?->getName(),
                        'type' => $eval['type'],
                        'stepValue' => $eval['stepValue'],
                        'reason' => $eval['reason'],
                    ];
                }
            }
        }

        return [
            'applied' => $applied,
            'suggested' => $suggested,
        ];
    }

    /**
     * Oznacza progresję jako zaaplikowaną w danym momencie.
     */
    public function markProgressionApplied(TrainingPlanProgression $progression): void
    {
        $progression->setLastAppliedAt(new \DateTimeImmutable());
        $this->entityManager->flush();
    }
}
