<?php

namespace App\Tests\Form;

use App\Entity\GoalType;
use App\Entity\TrainingGoal;
use App\Form\TrainingGoalType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

class TrainingGoalTypeTest extends KernelTestCase
{
    public function testSubmitValidData(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        /** @var EntityManagerInterface $em */
        $em = $container->get(EntityManagerInterface::class);
        $goalType = $em->getRepository(GoalType::class)->findOneBy(['name' => 'muscle_gain']);
        if (!$goalType) {
            $goalType = (new GoalType())
                ->setName('muscle_gain')
                ->setLabel('Budowa masy');
            $em->persist($goalType);
            $em->flush();
        }

        /** @var FormFactoryInterface $formFactory */
        $formFactory = $container->get('form.factory');

        $model = new TrainingGoal();
        $form = $formFactory->create(TrainingGoalType::class, $model, [
            'csrf_protection' => false,
        ]);

        $formData = [
            'goalType' => (string) $goalType->getId(),
            'fitnessLevel' => '2',
            'notes' => 'Budowanie bicepsa i tricepsa',
        ];

        $form->submit($formData);

        $this->assertTrue($form->isSynchronized());
        $this->assertTrue($form->isValid());

        $this->assertSame($goalType->getId(), $model->getGoalType()?->getId());
        $this->assertSame(2, $model->getFitnessLevel());
        $this->assertSame('Budowanie bicepsa i tricepsa', $model->getNotes());
    }
}
