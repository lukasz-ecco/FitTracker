<?php

namespace App\Tests\Service;

use App\Entity\TrainerTraineeConnection;
use App\Entity\TrainingPlan;
use App\Entity\User;
use App\Repository\TrainerTraineeConnectionRepository;
use App\Repository\TrainingPlanDayRepository;
use App\Repository\TrainingPlanRepository;
use App\Repository\UserRepository;
use App\Repository\WorkoutRepository;
use App\Service\TrainingPlanService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class TrainingPlanServiceTest extends TestCase
{
    private $em;
    private $validator;
    private $connectionRepo;
    private $userRepo;
    private $workoutRepo;
    private $planRepo;
    private $planDayRepo;
    private $service;

    protected function setUp(): void
    {
        $this->em = $this->createStub(EntityManagerInterface::class);
        $this->validator = $this->createStub(ValidatorInterface::class);
        $this->connectionRepo = $this->createStub(TrainerTraineeConnectionRepository::class);
        $this->userRepo = $this->createStub(UserRepository::class);
        $this->workoutRepo = $this->createStub(WorkoutRepository::class);
        $this->planRepo = $this->createStub(TrainingPlanRepository::class);
        $this->planDayRepo = $this->createStub(TrainingPlanDayRepository::class);

        $this->validator->method('validate')->willReturn(new ConstraintViolationList());

        $this->service = new TrainingPlanService(
            $this->em,
            $this->validator,
            $this->connectionRepo,
            $this->userRepo,
            $this->workoutRepo,
            $this->planRepo,
            $this->planDayRepo
        );
    }

    public function testCreatePlanForSelf(): void
    {
        $user = new User();
        $user->setEmail('user@test.com');
        $this->setUserId($user, 1);

        $plan = $this->service->createPlan($user, [
            'name' => 'Mój plan FBW',
            'description' => '3 dni w tygodniu'
        ]);

        $this->assertEquals('Mój plan FBW', $plan->getName());
        $this->assertEquals('3 dni w tygodniu', $plan->getDescription());
        $this->assertSame($user, $plan->getUser());
        $this->assertSame($user, $plan->getCreator());
        $this->assertFalse($plan->isActive());
    }

    public function testCreatePlanWithWorkoutsAndRestDay(): void
    {
        $user = new User();
        $this->setUserId($user, 1);

        $plan = $this->service->createPlan($user, [
            'name' => 'Plan PPL',
            'days' => [
                [
                    'name' => 'Push A',
                    'dayNumber' => 1,
                    'isRestDay' => false,
                    'notes' => 'Ciężko na klatkę'
                ],
                [
                    'name' => 'Regeneracja',
                    'dayNumber' => 2,
                    'isRestDay' => true,
                    'notes' => '10 000 kroków'
                ]
            ]
        ]);

        $days = $plan->getDays();
        $this->assertCount(2, $days);

        $day1 = $days[0];
        $this->assertEquals('Push A', $day1->getName());
        $this->assertEquals(1, $day1->getDayNumber());
        $this->assertFalse($day1->isRestDay());
        $this->assertEquals('Ciężko na klatkę', $day1->getDescription());

        $day2 = $days[1];
        $this->assertEquals('Regeneracja', $day2->getName());
        $this->assertEquals(2, $day2->getDayNumber());
        $this->assertTrue($day2->isRestDay());
        $this->assertEquals('10 000 kroków', $day2->getDescription());
    }

    public function testTrainerCanCreatePlanForAcceptedTrainee(): void
    {
        $trainer = new User();
        $trainer->setRoles(['ROLE_TRAINER']);
        $this->setUserId($trainer, 10);

        $trainee = new User();
        $trainee->setRoles(['ROLE_USER']);
        $this->setUserId($trainee, 20);

        $this->userRepo->method('find')->with(20)->willReturn($trainee);

        $connection = new TrainerTraineeConnection();
        $connection->setTrainer($trainer);
        $connection->setTrainee($trainee);
        $connection->setStatus('ACCEPTED');

        $this->connectionRepo->method('findAcceptedConnection')
            ->with($trainer, $trainee)
            ->willReturn($connection);

        $plan = $this->service->createPlan($trainer, [
            'name' => 'Plan dla Podopiecznego',
            'traineeId' => 20
        ]);

        $this->assertEquals('Plan dla Podopiecznego', $plan->getName());
        $this->assertSame($trainee, $plan->getUser());
        $this->assertSame($trainer, $plan->getCreator());
    }

    public function testTrainerCannotCreatePlanForNonTrainee(): void
    {
        $trainer = new User();
        $this->setUserId($trainer, 10);

        $randomUser = new User();
        $this->setUserId($randomUser, 99);

        $this->userRepo->method('find')->with(99)->willReturn($randomUser);
        $this->connectionRepo->method('findAcceptedConnection')
            ->with($trainer, $randomUser)
            ->willReturn(null);

        $this->expectException(AccessDeniedException::class);
        $this->service->createPlan($trainer, [
            'name' => 'Nielegalny plan',
            'traineeId' => 99
        ]);
    }

    public function testAddWorkoutToPlan(): void
    {
        $user = new User();
        $this->setUserId($user, 1);

        $plan = new TrainingPlan();
        $plan->setUser($user);
        $plan->setName('Plan testowy');

        $day = $this->service->addDayToPlan($plan, $user, [
            'name' => 'Legs Day',
            'dayNumber' => 3,
            'isRestDay' => false,
            'notes' => 'Przysiady 5x5'
        ]);

        $this->assertEquals('Legs Day', $day->getName());
        $this->assertEquals(3, $day->getDayNumber());
        $this->assertFalse($day->isRestDay());
        $this->assertSame($plan, $day->getTrainingPlan());
        $this->assertEquals('Przysiady 5x5', $day->getDescription());
    }

    private function setUserId(User $user, int $id): void
    {
        $reflection = new \ReflectionClass($user);
        $property = $reflection->getProperty('id');
        $property->setValue($user, $id);
    }
}
