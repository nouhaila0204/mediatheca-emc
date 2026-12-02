<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Edition;
use App\Entity\User;
use App\Enum\LoanStatus;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use App\Enum\ReservationStatus;
use App\Repository\MemberRepository;
use App\Service\CirculationException;
use App\Service\LoanService;
use App\Service\ReservationService;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[IsGranted('ROLE_ADHERENT')]
final class MemberController extends AbstractController
{
    #[Route('/mon-espace/{section}', name: 'app_member', defaults: ['section' => 'tableau-de-bord'], requirements: [
        'section' => 'tableau-de-bord|emprunts|reservations|historique|penalites|abonnement|profil',
    ], methods: ['GET'])]
    public function index(string $section, Request $request, MemberRepository $repository, ClockInterface $clock): Response
    {
        /** @var User $member */
        $member = $this->getUser();
        $id = $member->getId();
        $now = $clock->now()->setTimezone(new DateTimeZone('UTC'));
        $page = $request->query->getInt('page', 1);
        $filter = $request->query->getString('statut') === 'perdus' ? 'perdus' : '';
        $data = match ($section) {
            'tableau-de-bord' => ['summary' => $repository->summary($id, $now), 'loans' => array_slice($repository->loans($id, false, 1)['items'], 0, 3)],
            'abonnement' => ['summary' => $repository->summary($id, $now)],
            'emprunts' => $repository->loans($id, false, $page),
            'historique' => $repository->loans($id, true, $page, $filter === 'perdus') + ['filter' => $filter],
            'reservations' => ['items' => $repository->reservations($id)],
            'penalites' => ['items' => $repository->penalties($id)],
            'profil' => ['form' => $this->profileForm($member)],
        };

        return $this->render('member/'.$section.'.html.twig', $data + [
            'section' => $section,
            'now' => $now,
            'loanStatuses' => array_column(LoanStatus::cases(), null, 'value'),
            'reservationStatuses' => array_column(ReservationStatus::cases(), null, 'value'),
            'penaltyTypes' => array_column(PenaltyType::cases(), null, 'value'),
            'penaltyStatuses' => array_column(PenaltyStatus::cases(), null, 'value'),
        ]);
    }

    #[Route('/mon-espace/profil', name: 'app_member_profile_update', methods: ['POST'])]
    public function updateProfile(Request $request, EntityManagerInterface $manager): Response
    {
        /** @var User $member */
        $member = $this->getUser();
        $form = $this->profileForm($member)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $member->setDisplayName($form->getData()['displayName']);
            $manager->flush();
            $this->addFlash('success', 'Ton nom affiché a été mis à jour.');

            return $this->redirectToRoute('app_member', ['section' => 'profil'], Response::HTTP_SEE_OTHER);
        }

        return $this->render('member/profil.html.twig', ['section' => 'profil', 'form' => $form], new Response(status: 422));
    }

    #[Route('/mon-espace/emprunts/{id}/prolonger', name: 'app_member_renew', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function renew(int $id, Request $request, LoanService $loans): Response
    {
        $this->assertToken($request, 'renew-'.$id);
        try {
            $loan = $loans->renew($id, $this->getUser());
            $this->addFlash('success', 'Échéance prolongée jusqu’au '.$loan->getDueAt()->setTimezone(new DateTimeZone('Africa/Casablanca'))->format('d/m/Y à H:i').'.');
        } catch (CirculationException $error) {
            $this->addFlash('danger', $error->getMessage());
        }

        return $this->redirectToRoute('app_member', ['section' => 'emprunts'], Response::HTTP_SEE_OTHER);
    }

    #[Route('/mon-espace/reservations/{id}/annuler', name: 'app_member_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id, Request $request, ReservationService $reservations): Response
    {
        $this->assertToken($request, 'cancel-'.$id);
        try {
            $status = $reservations->cancel($id, $this->getUser())->getStatus()->label();
            $this->addFlash('success', 'Réservation mise à jour · '.$status.'.');
        } catch (CirculationException $error) {
            $this->addFlash('danger', $error->getMessage());
        }

        return $this->redirectToRoute('app_member', ['section' => 'reservations'], Response::HTTP_SEE_OTHER);
    }

    #[Route('/catalogue/edition/{id}/reserver', name: 'app_member_reserve', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reserve(int $id, Request $request, ReservationService $reservations, EntityManagerInterface $manager): Response
    {
        $this->assertToken($request, 'reserve-'.$id);
        $edition = $manager->find(Edition::class, $id) ?? throw $this->createNotFoundException();
        $work = $edition->getWork()->getId();
        /** @var User $member */
        $member = $this->getUser();
        try {
            $reservation = $reservations->reserve($id, $member->getId(), $request->request->getInt('site'), $member);
            $this->addFlash('success', 'Réservation créée · '.$reservation->getStatus()->label().'.');

            return $this->redirectToRoute('app_member', ['section' => 'reservations'], Response::HTTP_SEE_OTHER);
        } catch (CirculationException $error) {
            $this->addFlash('danger', $error->getMessage());

            return $this->redirectToRoute('app_document', ['id' => $work], Response::HTTP_SEE_OTHER);
        }
    }

    private function profileForm(User $member): \Symfony\Component\Form\FormInterface
    {
        return $this->createFormBuilder(['displayName' => $member->getDisplayName()], [
            'action' => $this->generateUrl('app_member_profile_update'), 'csrf_token_id' => 'edit-own-profile',
        ])->add('displayName', TextType::class, [
            'label' => 'Nom affiché',
            'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 150)],
        ])->getForm();
    }

    private function assertToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Le formulaire a expiré. Recharge la page.');
        }
    }
}
