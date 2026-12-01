<?php

namespace App\Tests\Controller\Api;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class TrainingPlanApiControllerTest extends WebTestCase
{
    private EntityManagerInterface $em;

    private function createAndLoginUser($client, array $roles = ['ROLE_USER']): User
    {
        $this->em = static::getContainer()->get('doctrine')->getManager();

        $user = new User();
        $user->setEmail('plan_test_' . uniqid() . '@example.com');
        $user->setPassword('password');
        $user->setRoles($roles);

        $this->em->persist($user);
        $this->em->flush();

        $jwtManager = static::getContainer()->get('lexik_jwt_authentication.jwt_manager');
        $token = $jwtManager->create($user);
        $client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer ' . $token);

        return $user;
    }

    public function testCreateAndGetTrainingPlan(): void
    {
        $client = static::createClient();
        $user = $this->createAndLoginUser($client);

        $payload = [
            'name' => 'Cykl Siłowy 3-dniowy',
            'description' => 'Budowanie siły i masy',
            'isActive' => true,
            'days' => [
                [
                    'name' => 'Dzień 1 - Klatka + Triceps',
                    'dayNumber' => 1,
                    'isRestDay' => false,
                    'notes' => 'Duży ciężar, przerwy 3 min'
                ],
                [
                    'name' => 'Dzień 2 - Regeneracja',
                    'dayNumber' => 2,
                    'isRestDay' => true,
                    'notes' => 'Spacer 10k kroków, sauna'
                ]
            ]
        ];

        $client->request('POST', '/api/training-plans', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload));
        $this->assertResponseStatusCodeSame(201);

        $response = json_decode($client->getResponse()->getContent(), true);
        $this->assertEquals('Cykl Siłowy 3-dniowy', $response['name']);
        $this->assertTrue($response['isActive']);
        $this->assertCount(2, $response['days']);
        $planId = $response['id'];

        // GET /api/training-plans
        $client->request('GET', '/api/training-plans');
        $this->assertResponseIsSuccessful();
        $list = json_decode($client->getResponse()->getContent(), true);
        $this->assertGreaterThanOrEqual(1, count($list));

        // GET /api/training-plans/active
        $client->request('GET', '/api/training-plans/active');
        $this->assertResponseIsSuccessful();
        $activePlan = json_decode($client->getResponse()->getContent(), true);
        $this->assertEquals($planId, $activePlan['id']);

        // POST /api/training-plans/{id}/days - dodanie kolejnego dnia
        $client->request('POST', "/api/training-plans/{$planId}/days", [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'name' => 'Dzień 3 - Plecy + Biceps',
            'dayNumber' => 3,
            'isRestDay' => false,
            'notes' => 'Wiosłowanie i podciąganie'
        ]));
        $this->assertResponseStatusCodeSame(201);
        $addedDay = json_decode($client->getResponse()->getContent(), true);
        $this->assertEquals('Dzień 3 - Plecy + Biceps', $addedDay['name']);
        $this->assertEquals(3, $addedDay['dayNumber']);
        $this->assertFalse($addedDay['isRestDay']);
        $dayId = $addedDay['id'];

        // PATCH /api/training-plans/days/{dayId} - edycja dnia
        $client->request('PATCH', "/api/training-plans/days/{$dayId}", [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'name' => 'Dzień 3 - Zaktualizowany',
            'description' => 'Nowe zalecenia do treningu'
        ]));
        $this->assertResponseIsSuccessful();
        $updatedDay = json_decode($client->getResponse()->getContent(), true);
        $this->assertEquals('Dzień 3 - Zaktualizowany', $updatedDay['name']);
        $this->assertEquals('Nowe zalecenia do treningu', $updatedDay['description']);

        // DELETE /api/training-plans/days/{dayId} - usunięcie dnia
        $client->request('DELETE', "/api/training-plans/days/{$dayId}");
        $this->assertResponseStatusCodeSame(204);
    }

    public function testRecommendedWorkoutAndStartSession(): void
    {
        $client = static::createClient();
        $user = $this->createAndLoginUser($client);

        // Utworzenie planu z 4 dniami cyklu (2 treningowe, 2 rest)
        $payload = [
            'name' => 'Plan FBW 4-dniowy',
            'cycleDays' => 4,
            'isActive' => true,
            'days' => [
                [
                    'name' => 'FBW A',
                    'dayNumber' => 1,
                    'isRestDay' => false,
                ],
                [
                    'name' => 'Regeneracja 1',
                    'dayNumber' => 2,
                    'isRestDay' => true,
                ],
                [
                    'name' => 'FBW B',
                    'dayNumber' => 3,
                    'isRestDay' => false,
                ],
                [
                    'name' => 'Regeneracja 2',
                    'dayNumber' => 4,
                    'isRestDay' => true,
                ]
            ]
        ];

        $client->request('POST', '/api/training-plans', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload));
        $this->assertResponseStatusCodeSame(201);
        $planData = json_decode($client->getResponse()->getContent(), true);
        $day1Id = $planData['days'][0]['id'];

        // GET /api/training-plans/active/recommended-workout
        $client->request('GET', '/api/training-plans/active/recommended-workout');
        $this->assertResponseIsSuccessful();
        $recommendation = json_decode($client->getResponse()->getContent(), true);

        $this->assertTrue($recommendation['hasActivePlan']);
        $this->assertNotNull($recommendation['recommendedWorkout']);
        $this->assertContains($recommendation['status'], ['TODAY', 'OVERDUE', 'NEXT_IN_CYCLE']);
        $this->assertNotEmpty($recommendation['allPlanWorkouts']);

        // POST /api/training-plans/days/{dayId}/start
        $client->request('POST', "/api/training-plans/days/{$day1Id}/start");
        $this->assertResponseStatusCodeSame(201);
        $startedSession = json_decode($client->getResponse()->getContent(), true);

        $this->assertEquals('FBW A', $startedSession['name']);
        $this->assertEquals('IN_PROGRESS', $startedSession['status']);
        $this->assertArrayHasKey('workoutExercises', $startedSession);
    }

    public function testStartedAndCompletedWorkoutDoesNotPollutePlanDays(): void
    {
        $client = static::createClient();
        $user = $this->createAndLoginUser($client);

        // 1. Utworzenie planu z 2 dniami (1 trening, 1 odpoczynek)
        $payload = [
            'name' => 'Cykl Testowy Czystości',
            'cycleDays' => 2,
            'isActive' => true,
            'days' => [
                [
                    'name' => 'Dzień 1 - Siłowy',
                    'dayNumber' => 1,
                    'isRestDay' => false,
                ],
                [
                    'name' => 'Dzień 2 - Odpoczynek',
                    'dayNumber' => 2,
                    'isRestDay' => true,
                ]
            ]
        ];

        $client->request('POST', '/api/training-plans', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload));
        $this->assertResponseStatusCodeSame(201);
        $planData = json_decode($client->getResponse()->getContent(), true);
        $this->assertCount(2, $planData['days']);
        $day1Id = $planData['days'][0]['id'];

        // 2. Przed uruchomieniem: plan ma dokładnie 2 dni
        $client->request('GET', '/api/training-plans/active');
        $this->assertResponseIsSuccessful();
        $activePlanBefore = json_decode($client->getResponse()->getContent(), true);
        $this->assertCount(2, $activePlanBefore['days']);

        // 3. Rozpoczęcie treningu z dnia 1 (tworzy sesję IN_PROGRESS)
        $client->request('POST', "/api/training-plans/days/{$day1Id}/start");
        $this->assertResponseStatusCodeSame(201);
        $session = json_decode($client->getResponse()->getContent(), true);
        $sessionId = $session['id'];
        $this->assertEquals('IN_PROGRESS', $session['status']);

        // 4. Po rozpoczęciu: aktywny plan NADAL ma dokładnie 2 dni (sesja IN_PROGRESS nie trafia do rozpiski planu)
        $client->request('GET', '/api/training-plans/active');
        $this->assertResponseIsSuccessful();
        $activePlanInProgress = json_decode($client->getResponse()->getContent(), true);
        $this->assertCount(2, $activePlanInProgress['days'], 'Sesja w toku nie może pojawiać się jako dodatkowy dzień w planie!');

        // 5. Ukończenie sesji treningowej (zmiana statusu na COMPLETED)
        $workoutRepo = static::getContainer()->get(\App\Repository\WorkoutRepository::class);
        $workoutEntity = $workoutRepo->find($sessionId);
        $this->assertNotNull($workoutEntity);
        $workoutEntity->setStatus('COMPLETED');
        $this->em->flush();

        // 6. Po ukończeniu treningu: aktywny plan NADAL ma dokładnie 2 dni (ukończona sesja NIE pojawia się w planie!)
        $client->request('GET', '/api/training-plans/active');
        $this->assertResponseIsSuccessful();
        $activePlanCompleted = json_decode($client->getResponse()->getContent(), true);
        $this->assertCount(2, $activePlanCompleted['days'], 'Ukończony trening historyczny nie może pojawiać się w planie jako kolejny dzień!');

        // 7. W liście treningów użytkownika (/api/workouts) jest ukończona sesja, a nie ma blueprintów planu
        $client->request('GET', '/api/workouts');
        $this->assertResponseIsSuccessful();
        $allWorkouts = json_decode($client->getResponse()->getContent(), true);
        $completedWorkoutsList = array_filter($allWorkouts, fn($w) => $w['id'] === $sessionId);
        $this->assertCount(1, $completedWorkoutsList);

        // Upewniamy się, że żaden element w /api/workouts nie jest szablonem o ID dnia
        $blueprintInWorkouts = array_filter($allWorkouts, fn($w) => $w['status'] === 'PLANNED');
        $this->assertCount(0, $blueprintInWorkouts, 'Szablony planu nie mogą zaśmiecać listy wykonanych treningów!');
    }
}
