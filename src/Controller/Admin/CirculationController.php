<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Entity\User;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Form\CirculationFormType;
use App\Security\CirculationAccess;
use App\Service\CirculationException;
use App\Service\LoanService;
use App\Service\PenaltyService;
use App\Service\ReservationService;
use App\Service\TransferService;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class CirculationController extends AbstractController
{
    public function __construct(
        private LoanService $loans,
        private ReservationService $reservations,
        private TransferService $transfers,
        private PenaltyService $penalties,
    ) {
    }

    #[AdminRoute(path: '/operations/{operation}/{id}', name: 'operation', options: [
        'defaults' => ['id' => 0],
        'requirements' => ['id' => '\d+'],
        'methods' => ['GET', 'POST'],
    ])]
    public function perform(string $operation, int $id, Request $request, EntityManagerInterface $manager): Response
    {
        /** @var User $actor */
        $actor = $this->getUser();
        CirculationAccess::staff($actor);
        if ($operation === 'remise') {
            CirculationAccess::admin($actor);
        }

        [$title, $class, $fields, $target, $requiresRecord] = match ($operation) {
            'emprunt' => ['Enregistrer un prêt', Copy::class, ['copy', 'member'], 'admin_loan_index', false],
            'retour' => ['Enregistrer un retour', Loan::class, ['loan', 'site'], 'admin_loan_index', false],
            'prolongation' => ['Prolonger le prêt', Loan::class, [], 'admin_loan_index', true],
            'reservation' => ['Créer une réservation', Edition::class, ['edition', 'member', 'site'], 'admin_reservation_index', false],
            'annulation' => ['Annuler la réservation', Reservation::class, [], 'admin_reservation_index', true],
            'expirations' => ['Traiter les réservations expirées', null, [], 'admin_reservation_index', false],
            'transfert' => ['Demander un transfert', Copy::class, ['copy', 'site'], 'admin_transfer_index', false],
            'expedition' => ['Expédier l’exemplaire', Transfer::class, [], 'admin_transfer_index', true],
            'reception' => ['Réceptionner l’exemplaire', Transfer::class, [], 'admin_transfer_index', true],
            'perte' => ['Déclarer une perte', Loan::class, [], 'admin_loan_index', true],
            'deterioration' => ['Déclarer une détérioration', Loan::class, ['site'], 'admin_loan_index', true],
            'reglement' => ['Enregistrer le règlement', Penalty::class, [], 'admin_penalty_index', true],
            'remise' => ['Remettre la pénalité', Penalty::class, [], 'admin_penalty_index', true],
            default => throw $this->createNotFoundException(),
        };
        if (($requiresRecord && $id <= 0) || ($class === null && $id > 0)) {
            throw $this->createNotFoundException();
        }
        $record = $id > 0 ? $manager->find($class, $id) : null;
        if ($id > 0 && $record === null) {
            throw $this->createNotFoundException();
        }
        if ($record !== null) {
            $selectedField = match ($class) {
                Copy::class => 'copy',
                Edition::class => 'edition',
                Loan::class => 'loan',
                default => '',
            };
            $fields = array_values(array_diff($fields, [$selectedField]));
        }

        $form = $this->createForm(CirculationFormType::class, [], [
            'fields' => $fields,
            'csrf_token_id' => 'circulation-'.$operation.'-'.$id,
        ])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $feedback = $this->execute($operation, $id, $form->getData(), $actor);
                $this->addFlash('success', $feedback);

                $highlight = $id > 0 && !in_array($operation, ['emprunt', 'reservation', 'transfert'], true)
                    ? ['fiche' => $id] : [];

                return $this->redirectToRoute($target, $highlight, Response::HTTP_SEE_OTHER);
            } catch (CirculationException $error) {
                $this->addFlash('danger', $error->getMessage());

                return $this->redirectToRoute('admin_operation', ['operation' => $operation, 'id' => $id], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('admin/circulation.html.twig', [
            'title' => $title,
            'operation' => $operation,
            'form' => $form,
            'record' => $record,
            'states' => match (true) {
                $record instanceof Loan => LoanStatus::cases(),
                $record instanceof Transfer => TransferStatus::cases(),
                $record instanceof Reservation => ReservationStatus::cases(),
                default => [],
            },
            'back' => $target,
        ], $form->isSubmitted() ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    private function execute(string $operation, int $id, array $data, User $actor): string
    {
        $record = $id ?: ($data['copy'] ?? $data['edition'] ?? $data['loan'] ?? null)?->getId();

        return match ($operation) {
            'emprunt' => 'Prêt enregistré. Retour prévu le '.$this->formatDate($this->loans->checkout($record, $data['member']->getId(), $actor)->getDueAt()).'.',
            'retour' => $this->returnMessage($this->loans->returnLoan($record, $data['site']->getId(), $actor)),
            'prolongation' => 'Prêt prolongé jusqu’au '.$this->formatDate($this->loans->renew($id, $actor)->getDueAt()).'.',
            'reservation' => 'Réservation créée. Statut actuel : '.$this->reservations->reserve($record, $data['member']->getId(), $data['site']->getId(), $actor)->getStatus()->label().'.',
            'annulation' => 'Réservation mise à jour. Statut actuel : '.$this->reservations->cancel($id, $actor)->getStatus()->label().'.',
            'expirations' => sprintf('%d réservation(s) expirée(s).', $this->reservations->expireDue()),
            'transfert' => sprintf('Transfert nº %d demandé.', $this->transfers->request($record, $data['site']->getId(), $actor)->getId()),
            'expedition' => 'Le transfert est '.$this->transfers->send($id, $actor)->getStatus()->label().'.',
            'reception' => 'Le transfert est '.$this->transfers->receive($id, $actor)->getStatus()->label().'.',
            'perte' => 'Perte enregistrée. Pénalité de '.$this->penalties->declareLoss($id, $actor)->getAmount().' MAD.',
            'deterioration' => 'Détérioration enregistrée. Pénalité de '.$this->penalties->declareDamage($id, $data['site']->getId(), $actor)->getAmount().' MAD.',
            'reglement' => 'Pénalité '.$this->penalties->settle($id, $actor)->getStatus()->label().'.',
            'remise' => 'Pénalité '.$this->penalties->waive($id, $actor)->getStatus()->label().'.',
        };
    }

    private function returnMessage(array $result): string
    {
        return sprintf('Retour le %s. Retard : %d jour(s). Pénalité : %s MAD. Exemplaire : %s.%s',
            $this->formatDate($result['loan']->getClosedAt()),
            $result['lateDays'],
            $result['penalty']?->getAmount() ?? '0.00',
            $result['loan']->getCopy()->getStatus()->label(),
            $result['next'] === null ? '' : sprintf(' Réservation nº %d · %s.', $result['next']->getId(), $result['next']->getStatus()->label()),
        );
    }

    private function formatDate(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('Africa/Casablanca'))->format('d/m/Y à H:i');
    }
}
