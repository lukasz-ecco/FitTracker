<?php

namespace App\Repository;

use App\Entity\TrainingPlan;
use App\Entity\TrainingPlanDayExercise;
use App\Entity\TrainingPlanProgression;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TrainingPlanProgression>
 */
class TrainingPlanProgressionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TrainingPlanProgression::class);
    }

    /**
     * @return TrainingPlanProgression[]
     */
    public function findByPlan(TrainingPlan $plan): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.planDayExercise', 'pde')->addSelect('pde')
            ->leftJoin('pde.exercise', 'e')->addSelect('e')
            ->leftJoin('pde.planDay', 'pd')->addSelect('pd')
            ->andWhere('p.trainingPlan = :plan')
            ->setParameter('plan', $plan)
            ->orderBy('pd.dayNumber', 'ASC')
            ->addOrderBy('pde.orderIndex', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByExercise(TrainingPlanDayExercise $exercise): ?TrainingPlanProgression
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.planDayExercise = :exercise')
            ->setParameter('exercise', $exercise)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
