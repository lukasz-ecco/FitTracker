<?php

namespace App\Controller\Api;

use App\Entity\TrainingPlan;
use App\Entity\TrainingPlanDayExercise;
use App\Entity\User;
use App\Repository\TrainingPlanDayExerciseRepository;
use App\Repository\TrainingPlanProgressionRepository;
use App\Repository\TrainingPlanRepository;
use App\Service\TrainingPlan\Progression\TrainingPlanProgressionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/training-plans')]
#[IsGranted('ROLE_USER')]
class TrainingPlanProgressionApiController extends AbstractController
{
    #[Route('/{planId}/progressions', name: 'api_training_plan_progressions_list', requirements: ['planId' => '\d+'], methods: ['GET'])]
    public function listPlanProgressions(
        int $planId,
        TrainingPlanRepository $planRepository,
        TrainingPlanProgressionRepository $progressionRepository
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();
        $plan = $planRepository->find($planId);

        if (!$plan) {
            return new JsonResponse(['message' => 'Nie znaleziono planu treningowego.'], Response::HTTP_NOT_FOUND);
        }

        if ($plan->getUser()->getId() !== $user->getId() && $plan->getCreator()?->getId() !== $user->getId()) {
            return new JsonResponse(['message' => 'Brak uprawnień do tego planu.'], Response::HTTP_FORBIDDEN);
        }

        $progressions = $progressionRepository->findByPlan($plan);

        return $this->json($progressions, Response::HTTP_OK, [], [
            'groups' => ['plan:read:full', 'progression:read', 'exercise:read']
        ]);
    }

    #[Route('/days/exercises/{exerciseId}/progression', name: 'api_training_plan_exercise_progression_get', requirements: ['exerciseId' => '\d+'], methods: ['GET'])]
    public function getExerciseProgression(
        int $exerciseId,
        TrainingPlanDayExerciseRepository $exerciseRepository,
        TrainingPlanProgressionService $progressionService
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();
        $exercise = $exerciseRepository->find($exerciseId);

        if (!$exercise) {
            return new JsonResponse(['message' => 'Nie znaleziono ćwiczenia w planie.'], Response::HTTP_NOT_FOUND);
        }

        $plan = $exercise->getPlanDay()?->getTrainingPlan();
        if (!$plan || ($plan->getUser()->getId() !== $user->getId() && $plan->getCreator()?->getId() !== $user->getId())) {
            return new JsonResponse(['message' => 'Brak uprawnień.'], Response::HTTP_FORBIDDEN);
        }

        $evaluation = $progressionService->evaluateExerciseProgression($exercise, $user);
        $progression = $exercise->getProgression();

        return $this->json([
            'progression' => $progression,
            'evaluation' => $evaluation,
        ], Response::HTTP_OK, [], [
            'groups' => ['plan:read:full', 'progression:read']
        ]);
    }

    #[Route('/days/exercises/{exerciseId}/progression', name: 'api_training_plan_exercise_progression_save', requirements: ['exerciseId' => '\d+'], methods: ['POST', 'PUT'])]
    public function saveExerciseProgression(
        int $exerciseId,
        Request $request,
        TrainingPlanDayExerciseRepository $exerciseRepository,
        TrainingPlanProgressionService $progressionService
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();
        $exercise = $exerciseRepository->find($exerciseId);

        if (!$exercise) {
            return new JsonResponse(['message' => 'Nie znaleziono ćwiczenia w planie.'], Response::HTTP_NOT_FOUND);
        }

        $plan = $exercise->getPlanDay()?->getTrainingPlan();
        if (!$plan || ($plan->getUser()->getId() !== $user->getId() && $plan->getCreator()?->getId() !== $user->getId())) {
            return new JsonResponse(['message' => 'Brak uprawnień.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $progression = $progressionService->saveProgression($exercise, $data);
        $evaluation = $progressionService->evaluateExerciseProgression($exercise, $user);

        return $this->json([
            'progression' => $progression,
            'evaluation' => $evaluation,
        ], Response::HTTP_OK, [], [
            'groups' => ['plan:read:full', 'progression:read']
        ]);
    }

    #[Route('/days/exercises/{exerciseId}/progression', name: 'api_training_plan_exercise_progression_delete', requirements: ['exerciseId' => '\d+'], methods: ['DELETE'])]
    public function deleteExerciseProgression(
        int $exerciseId,
        TrainingPlanDayExerciseRepository $exerciseRepository,
        TrainingPlanProgressionService $progressionService
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();
        $exercise = $exerciseRepository->find($exerciseId);

        if (!$exercise) {
            return new JsonResponse(['message' => 'Nie znaleziono ćwiczenia w planie.'], Response::HTTP_NOT_FOUND);
        }

        $plan = $exercise->getPlanDay()?->getTrainingPlan();
        if (!$plan || ($plan->getUser()->getId() !== $user->getId() && $plan->getCreator()?->getId() !== $user->getId())) {
            return new JsonResponse(['message' => 'Brak uprawnień.'], Response::HTTP_FORBIDDEN);
        }

        $progressionService->removeProgression($exercise);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/days/exercises/{exerciseId}/progression/apply', name: 'api_training_plan_exercise_progression_apply', requirements: ['exerciseId' => '\d+'], methods: ['POST'])]
    public function applyExerciseProgression(
        int $exerciseId,
        TrainingPlanDayExerciseRepository $exerciseRepository,
        TrainingPlanProgressionService $progressionService
    ): JsonResponse {
        /** @var User $user */
        $user = $this->getUser();
        $exercise = $exerciseRepository->find($exerciseId);

        if (!$exercise) {
            return new JsonResponse(['message' => 'Nie znaleziono ćwiczenia w planie.'], Response::HTTP_NOT_FOUND);
        }

        $plan = $exercise->getPlanDay()?->getTrainingPlan();
        if (!$plan || ($plan->getUser()->getId() !== $user->getId() && $plan->getCreator()?->getId() !== $user->getId())) {
            return new JsonResponse(['message' => 'Brak uprawnień.'], Response::HTTP_FORBIDDEN);
        }

        $result = $progressionService->applyProgressionToPlanExercise($exercise);

        return $this->json($result, Response::HTTP_OK);
    }
}
