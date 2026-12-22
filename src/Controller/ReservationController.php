<?php

namespace App\Controller;

use App\Entity\Reservation;
use App\Form\ReservationType;
use App\Service\EntrepriseCourante;
use App\Service\HereMapsService;
use App\Service\Tarification;
use App\Service\PdfGenerator;
use App\Service\RecalculPrix;
use App\Service\ReservationAccess;
use App\Service\ReservationCreator;
use App\Service\SmsNotifier;
use App\Service\TelephoneVerifie;
use App\Repository\ForfaitRepository;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/reservation')]
class ReservationController extends AbstractController
{
    public function __construct(
        private HereMapsService $hereMapsService,
        private ReservationAccess $access,
        private ReservationCreator $creator,
        private Tarification $tarification,
        private TelephoneVerifie $telephoneVerifie,
        private RecalculPrix $recalculPrix,
    ) {}

    #[Route('', name: 'reservation_index', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $reservation = new Reservation();
        $form = $this->createForm(ReservationType::class, $reservation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $reservation->setDateHeureDepart(ReservationCreator::fusionnerDateHeure(
                $form->get('dateDepart')->getData(),
                $form->get('heureDepart')->getData(),
            ));

            // Le serveur refait le calcul : prix, distance et durée envoyés par le navigateur sont ignorés (audit #1)
            if ($erreur = $this->recalculPrix->appliquer($reservation)) {
                if ($request->isXmlHttpRequest()) {
                    return new JsonResponse(['error' => $erreur], 400);
                }
                $this->addFlash('error', $erreur);
                return $this->redirectToRoute('reservation_index');
            }

            $this->creator->enregistrer($reservation);
            $this->access->grant($reservation->getId());

            // Appel AJAX depuis reservation.js → l'ID, et le prix du serveur pour le récapitulatif
            if ($request->isXmlHttpRequest()) {
                return new JsonResponse([
                    'id'          => $reservation->getId(),
                    'prix'        => $reservation->getPrix(),
                    'distance_km' => $reservation->getDistance(),
                    'duree_min'   => $reservation->getDuree(),
                ]);
            }

            // Appel normal (fallback) → re-render avec tab3
            return $this->render('reservation/index.html.twig', [
                'form'         => $form->createView(),
                'here_api_key' => $this->getParameter('here_api_key'),
                'vehicles'     => $this->tarification->categoriesProposees(),
                'reservation'  => $reservation,
                'show_tab3'    => true,
            ]);
        }

        return $this->render('reservation/index.html.twig', [
            'form'         => $form->createView(),
            'here_api_key' => $this->getParameter('here_api_key'),
            'vehicles'     => $this->tarification->categoriesProposees(),
        ]);
    }

    #[Route('/{id}/confirm', name: 'reservation_confirm', methods: ['POST'])]
    public function confirmReservation(
        int $id,
        Request $request,
        ReservationRepository $repo,
        EntityManagerInterface $em,
        SmsNotifier $smsNotifier
    ): JsonResponse {
        $reservation = $repo->find($id);
        if (!$reservation || !($this->access->ownsInSession($id) || $this->access->isAdmin())) {
            return new JsonResponse(['ok' => false, 'error' => 'Reservation introuvable'], 404);
        }

        $payload     = json_decode($request->getContent() ?: '[]', true) ?? [];
        $clientPhone = $payload['clientPhone'] ?? null;
        $prenom      = $payload['prenom'] ?? null;
        $infos       = $payload['informationsComplementaires'] ?? null;
        $modeReglement = $payload['modeReglement'] ?? null;
        $bypassOtp   = (bool) ($payload['bypassOtp'] ?? false);

        // OTP bypass: only allowed for authenticated ROLE_ADMIN or ROLE_REGULATEUR
        if ($bypassOtp && !$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_REGULATEUR')) {
            return new JsonResponse(['ok' => false, 'error' => 'Non autorisé'], 403);
        }

        // Visiteur : le serveur exige un numéro validé par code SMS, et c'est CE numéro qui est enregistré
        // (le navigateur ne peut plus sauter l'étape ni changer de numéro après coup — audit #2)
        if (!$bypassOtp) {
            $verifie = $this->telephoneVerifie->numero();
            if ($verifie === null) {
                return new JsonResponse([
                    'ok'    => false,
                    'error' => 'Merci de valider votre numéro avec le code reçu par SMS.',
                ], 403);
            }
            $clientPhone = $verifie;
        }

        // Infos client (brique « Créer une réservation »)
        $this->creator->renseignerClient($reservation, $prenom, $clientPhone, $infos, $modeReglement);
        $em->flush();

        $smsNotifier->notifyReservation($reservation, $clientPhone);

        // Un code SMS ne sert qu'à une seule réservation
        if (!$bypassOtp) {
            $this->telephoneVerifie->oublier();
        }

        return new JsonResponse([
            'ok'       => true,
            'redirect' => $this->access->url('reservation_success', $reservation->getId()),
        ]);
    }

    #[Route('/{id}/success', name: 'reservation_success', methods: ['GET'])]
    public function reservationSuccess(int $id, Request $request, ReservationRepository $repo): Response
    {
        $reservation = $repo->find($id);

        if (!$reservation || !$this->access->isAllowed($request, $id)) {
            $this->addFlash('error', 'Reservation introuvable.');
            return $this->redirectToRoute('app_home');
        }

        return $this->render('reservation/success.html.twig', [
            'reservation' => $reservation,
            'pdf_url'     => $this->access->url('reservation_pdf', $id),
        ]);
    }

    #[Route('/quick-book', name: 'reservation_quick_book', methods: ['POST'])]
    public function quickBook(Request $request, ForfaitRepository $forfaitRepo, EntrepriseCourante $entrepriseCourante): JsonResponse
    {
        // Réservation rapide : réservée à l'équipe (admin, régulateur ; collaborateurs plus tard) — D-111, audit #6
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_REGULATEUR')) {
            return new JsonResponse(['error' => 'Réservation rapide réservée à l\'équipe ZenCAR.'], 403);
        }

        $data      = json_decode($request->getContent(), true) ?? [];
        $forfaitId = (int) ($data['forfaitId'] ?? 0);
        $prenom    = trim($data['prenom'] ?? '');
        $phone     = trim($data['telephone'] ?? '');
        $mode      = $data['modeReglement'] ?? null;

        if (!$forfaitId || !$prenom || !$phone) {
            return new JsonResponse(['error' => 'Prénom, téléphone et forfait sont obligatoires.'], 400);
        }

        $forfait = $forfaitRepo->find($forfaitId);
        if (!$forfait || !$forfait->isActif() || $forfait->getEntreprise() !== $entrepriseCourante->get()) {
            return new JsonResponse(['error' => 'Forfait introuvable.'], 404);
        }

        $reservation = $this->creator->depuisForfait($forfait, $prenom, $phone, $mode, (int) ($data['offsetMinutes'] ?? 0));
        $this->access->grant($reservation->getId());

        return new JsonResponse([
            'redirect' => $this->access->url('reservation_success', $reservation->getId()),
        ]);
    }

    #[Route('/{id}/bon-commande.pdf', name: 'reservation_pdf', methods: ['GET'])]
    public function pdf(int $id, Request $request, ReservationRepository $repo, PdfGenerator $pdf): Response
    {
        $reservation = $repo->find($id);
        if (!$reservation || !$this->access->isAllowed($request, $id)) {
            throw $this->createNotFoundException('Réservation introuvable.');
        }

        return $pdf->bonDeCommande($reservation);
    }

    #[Route('/calculate-trip', name: 'reservation_calculate_trip', methods: ['POST'])]
    public function calculateTrip(Request $request, RateLimiterFactory $calculTrajetLimiter): JsonResponse
    {
        // Chaque calcul appelle HERE Maps (payant) : 60 par heure et par adresse IP (audit #9)
        if (!$calculTrajetLimiter->create($request->getClientIp() ?? 'inconnue')->consume()->isAccepted()) {
            return new JsonResponse(['error' => 'Trop de calculs de trajet. Réessayez dans un moment ou appelez-nous au 06 74 03 96 94.'], 429);
        }

        $data    = json_decode($request->getContent(), true);
        $pickup  = $data['pickup'] ?? null;
        $dropoff = $data['dropoff'] ?? null;
        $stop    = ($data['stopEnabled'] ?? false) ? ($data['stop'] ?? null) : null;
        $heure   = (int) ($data['heure'] ?? date('G'));

        if (!$pickup || !$dropoff) {
            return new JsonResponse(['error' => 'Adresse de depart ou arrivee manquante.'], 400);
        }

        $distanceInfos = $this->hereMapsService->getDistanceAndDurationWithStop($pickup, $dropoff, $stop);
        if (isset($distanceInfos['error'])) {
            return new JsonResponse($distanceInfos, 400);
        }

        $prixParCategorie = $this->tarification->estimerToutesCategories(
            $distanceInfos['distance_km'],
            $heure
        );

        // Le public ne voit que le prix : ni commission ni net chauffeur (audit #9)
        $prixPublics = array_map(
            static fn (array $p): array => [
                'prix_total'      => $p['prix_total'],
                'majoration_nuit' => $p['majoration_nuit'],
            ],
            $prixParCategorie,
        );

        return new JsonResponse([
            'distance_km'  => $distanceInfos['distance_km'],
            'duration_min' => $distanceInfos['duration_min'],
            'prix'         => $prixPublics,
        ]);
    }
}
