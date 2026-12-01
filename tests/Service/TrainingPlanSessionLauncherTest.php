<?php

namespace App\Tests\Service;

use App\Entity\Exercises;
use App\Entity\TrainingPlan;
use App\Entity\TrainingPlanDay;
use App\Entity\TrainingPlanDayExercise;
use App\Entity\TrainingPlanDayExerciseSet;
use App\Entity\User;
use App\Repository\TrainingPlanDayRepository;
use App\Service\TrainingPlan\TrainingPlanSessionLauncher;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class TrainingPlanSessionLauncherTest extends TestCase
{
    private $em;
    private $planDayRepo;
    private TrainingPlanSessionLauncher $launcher;

    protected function setUp(): void
    {
        $this->em = $this->createStub(EntityManagerInterface::class);
        $this->planDayRepo = $this->createStub(TrainingPlanDayRepository::class);

        $this->launcher = new TrainingPlanSessionLauncher(
            $this->em,
            $this->planDayRepo
        );
    }

    private function setEntityId(object $entity, int $id): void
    {
        $ref = new \ReflectionClass($entity);
        $prop = $ref->getProperty('id');
        $prop->setValue($entity, $id);
    }

    public function testStartWorkoutFromPlanClonesExercisesAndSets(): void
    {
        $user = new User();
        $this->setEntityId($user, 1);

        $plan = new TrainingPlan();
        $this->setEntityId($plan, 10);
        $plan->setUser($user);

        $planDay = new TrainingPlanDay();
        $this->setEntityId($planDay, 101);
        $planDay->setName('FBW A');
        $planDay->setDescription('Opis sesji');
        $planDay->setTrainingPlan($plan);
        $planDay->setDayNumber(1);

        $exercise = new Exercises();
        $this->setEntityId($exercise, 5);
        $exercise->setName('Wyciskanie sztangi');

        $de = new TrainingPlanDayExercise();
        $de->setExercise($exercise);
        $de->setOrderIndex(1);
        $de->setNotes('Technika 3-1-X-1');

        $s1 = new TrainingPlanDayExerciseSet();
        $s1->setSetNumber(1);
        $s1->setReps(10);
        $s1->setWeight(80.0);

        $de->addSet($s1);
        $planDay->addExercise($de);

        $this->planDayRepo->method('find')->with(101)->willReturn($planDay);

        $session = $this->launcher->startWorkoutFromPlan($user, 101);

        $this->assertEquals('FBW A', $session->getName());
        $this->assertEquals('Opis sesji', $session->getDescription());
        $this->assertEquals('IN_PROGRESS', $session->getStatus());
        $this->assertEquals(1, $session->getDayNumber());
        $this->assertSame($plan, $session->getTrainingPlan());
        $this->assertSame($planDay, $session->getPlanDay());
        $this->assertCount(1, $session->getWorkoutExercises());

        $clonedWe = $session->getWorkoutExercises()[0];
        $this->assertSame($exercise, $clonedWe->getExercise());
        $this->assertEquals('Technika 3-1-X-1', $clonedWe->getNotes());
        $this->assertCount(1, $clonedWe->getWorkoutExerciseSets());

        $clonedSet = $clonedWe->getWorkoutExerciseSets()[0];
        $this->assertEquals(1, $clonedSet->getSetNumber());
        $this->assertEquals(10, $clonedSet->getReps());
        $this->assertEquals(80.0, $clonedSet->getWeight());
        $this->assertFalse($clonedSet->isCompleted());
    }

    public function testStartWorkoutThrowsNotFoundWhenWorkoutDoesNotExist(): void
    {
        $user = new User();
        $this->setEntityId($user, 1);

        $this->planDayRepo->method('find')->with(999)->willReturn(null);

        $this->expectException(NotFoundHttpException::class);
        $this->launcher->startWorkoutFromPlan($user, 999);
    }

    public function testStartWorkoutThrowsAccessDeniedWhenPlanNotOwned(): void
    {
        $owner = new User();
        $this->setEntityId($owner, 1);

        $stranger = new User();
        $this->setEntityId($stranger, 2);

        $plan = new TrainingPlan();
        $this->setEntityId($plan, 10);
        $plan->setUser($owner);

        $planDay = new TrainingPlanDay();
        $this->setEntityId($planDay, 101);
        $planDay->setTrainingPlan($plan);

        $this->planDayRepo->method('find')->with(101)->willReturn($planDay);

        $this->expectException(AccessDeniedException::class);
        $this->launcher->startWorkoutFromPlan($stranger, 101);
    }
}
