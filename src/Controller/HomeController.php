<?php

namespace App\Controller;

// Entité Reservation = représente une ligne dans la table 'reservation'
use App\Entity\Contact;


// Formulaire Symfony lié à l'entité Reservation
use App\Form\ContactType;

// Permet de manipuler la base de données avec Doctrine
use App\Entity\Reservation;

// Récupère les données de la requête HTTP (formulaire, etc.)
use App\Form\ReservationType;

// Permet de retourner une réponse HTTP
use Doctrine\ORM\EntityManagerInterface;

// Annotation pour définir les routes
use Symfony\Component\HttpFoundation\Request;

// Classe de base pour tous les contrôleurs Symfony
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

// ✅ AJOUTS
use App\Repository\ForfaitRepository;
use App\Repository\ReservationRepository;
use App\Service\PhoneNormalizerService;
use App\Service\ReservationAccess;
use App\Service\EntrepriseCourante;
use App\Service\ReservationCreator;
use App\Service\Tarification;
use App\Service\SmsNotifier;
use App\Service\TelephoneVerifie;
use App\Service\RecalculPrix;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class HomeController extends AbstractController
{
    public function __construct(
        private ReservationAccess $access,
        private ReservationCreator $creator,
        private Tarification $tarification,
        private EntrepriseCourante $entrepriseCourante,
        private TelephoneVerifie $telephoneVerifie,
        private RecalculPrix $recalculPrix,
    ) {}

    // Route pour la page des services
    #[Route('/services', name: 'app_services')]
    public function services(): Response
    {
        return $this->render('services.html.twig');
    }

    // Landing page SEO — "taxi marseille"
    #[Route('/taxi-marseille', name: 'app_taxi_marseille', methods: ['GET', 'POST'])]
    public function taxiMarseille(Request $request, SmsNotifier $smsNotifier, PhoneNormalizerService $phoneNormalizer): Response
    {
        $reservation = new Reservation();
        $form = $this->createForm(ReservationType::class, $reservation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $date  = $form->get('dateDepart')->getData();
            $heure = $form->get('heureDepart')->getData();

            if ($fusion = ReservationCreator::fusionnerDateHeure($date, $heure)) {
                $reservation->setDateHeureDepart($fusion);
            }

            $prenom      = (string) $request->request->get('prenom', '');
            $clientPhone = $request->request->get('fullPhone')
                ?? $request->request->get('guestPhone')
                ?? $request->request->get('clientPhone')
                ?? null;
            $clientPhone = $phoneNormalizer->normalize($clientPhone, 'FR');

            // Sans numéro validé par code SMS côté serveur : ni réservation ni SMS (audit #2)
            if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_REGULATEUR')) {
                if (($verifie = $this->telephoneVerifie->numero()) === null) {
                    $this->addFlash('error', 'Merci de valider votre numéro avec le code reçu par SMS.');
                    return $this->redirectToRoute($request->attributes->get('_route'));
                }
                $clientPhone = $verifie;
                $this->telephoneVerifie->oublier();
            }

            // Prix recalculé par le serveur (audit #1)
            if ($erreur = $this->recalculPrix->appliquer($reservation)) {
                $this->addFlash('error', $erreur);
                return $this->redirectToRoute($request->attributes->get('_route'));
            }

            $this->creator->enregistrer($reservation);
            $smsNotifier->notifyReservation($reservation, $clientPhone, $prenom);

            $this->access->grant($reservation->getId());
            return $this->redirect($this->access->url('reservation_success_with_id', $reservation->getId()));
        }

        return $this->render('taxi-marseille.html.twig', [
            'form'     => $form->createView(),
            'vehicles' => $this->tarification->categoriesProposees(),
        ]);
    }

    // Landing page SEO — "taxi aéroport marseille"
    #[Route('/taxi-aeroport-marseille', name: 'app_taxi_aeroport', methods: ['GET'])]
    public function taxiAeroport(ForfaitRepository $forfaitRepo): Response
    {
        return $this->render('taxi-aeroport-marseille.html.twig', [
            'forfaits' => $forfaitRepo->findActifs($this->entrepriseCourante->get()),
        ]);
    }

    // Landing page SEO — "taxi gare saint-charles marseille"
    #[Route('/taxi-gare-saint-charles', name: 'app_taxi_gare', methods: ['GET'])]
    public function taxiGare(ForfaitRepository $forfaitRepo): Response
    {
        return $this->render('taxi-gare-saint-charles.html.twig', [
            'forfaits' => $forfaitRepo->findActifs($this->entrepriseCourante->get()),
        ]);
    }

    // Page transport seniors & EHPAD
    #[Route('/transport-seniors-marseille', name: 'app_transport_seniors', methods: ['GET'])]
    public function transportSeniors(): Response
    {
        return $this->render('transport-seniors-marseille.html.twig');
    }

    // Landing page SEO — "taxi calanques marseille"
    #[Route('/taxi-calanques-marseille', name: 'app_taxi_calanques', methods: ['GET'])]
    public function taxiCalanques(ForfaitRepository $forfaitRepo): Response
    {
        return $this->render('taxi-calanques-marseille.html.twig', [
            'forfaits' => $forfaitRepo->findActifs($this->entrepriseCourante->get()),
        ]);
    }

    // Landing page SEO — "vtc marseille"
    #[Route('/vtc-marseille', name: 'app_vtc_marseille', methods: ['GET'])]
    public function vtcMarseille(ForfaitRepository $forfaitRepo): Response
    {
        return $this->render('vtc-marseille.html.twig', [
            'forfaits' => $forfaitRepo->findActifs($this->entrepriseCourante->get()),
        ]);
    }

    // Pages légales
    #[Route('/mentions-legales', name: 'app_mentions_legales', methods: ['GET'])]
    public function mentionsLegales(): Response
    {
        return $this->render('mentions-legales.html.twig');
    }

    #[Route('/politique-confidentialite', name: 'app_confidentialite', methods: ['GET'])]
    public function politiqueConfidentialite(): Response
    {
        return $this->render('politique-confidentialite.html.twig');
    }

    // Route pour la page de contact
    #[Route('/contact', name: 'app_contact')]
    public function contact(Request $request, EntityManagerInterface $entityManager, MailerInterface $mailer): Response
    {
        $contact = new Contact();
        $form = $this->createForm(ContactType::class, $contact);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $contact->setCreatedAt(new \DateTimeImmutable());
            $entityManager->persist($contact);
            $entityManager->flush();

            // Envoi email de notification à l'admin
            try {
                $adminEmail = (new Email())
                    ->from('noreply@dzencar.fr')
                    ->to('mohamedguiliano@yahoo.com')
                    ->replyTo($contact->getEmail())
                    ->subject('📩 Nouveau message ZenCAR — ' . $contact->getName())
                    ->html(
                        '<h2 style="color:#ff5630;">Nouveau message via le formulaire ZenCAR</h2>'
                        . '<table style="font-family:Arial,sans-serif;font-size:15px;border-collapse:collapse;width:100%">'
                        . '<tr><td style="padding:8px;font-weight:bold;width:120px">Nom</td><td style="padding:8px">' . htmlspecialchars($contact->getName()) . '</td></tr>'
                        . '<tr style="background:#f5f5f5"><td style="padding:8px;font-weight:bold">Email</td><td style="padding:8px"><a href="mailto:' . $contact->getEmail() . '">' . htmlspecialchars($contact->getEmail()) . '</a></td></tr>'
                        . '<tr><td style="padding:8px;font-weight:bold">Téléphone</td><td style="padding:8px"><a href="tel:' . $contact->getPhone() . '">' . htmlspecialchars($contact->getPhone()) . '</a></td></tr>'
                        . '<tr style="background:#f5f5f5"><td style="padding:8px;font-weight:bold;vertical-align:top">Message</td><td style="padding:8px">' . nl2br(htmlspecialchars($contact->getMessage())) . '</td></tr>'
                        . '</table>'
                        . '<p style="color:#999;font-size:13px;margin-top:20px">Envoyé le ' . $contact->getCreatedAt()->format('d/m/Y à H:i') . '</p>'
                    );

                $mailer->send($adminEmail);

                // Email de confirmation au client
                $clientEmail = (new Email())
                    ->from('noreply@dzencar.fr')
                    ->to($contact->getEmail())
                    ->subject('✅ ZenCAR — Votre message a bien été reçu')
                    ->html(
                        '<h2 style="color:#ff5630;">Bonjour ' . htmlspecialchars($contact->getName()) . ',</h2>'
                        . '<p style="font-family:Arial,sans-serif;font-size:15px;">Votre message a bien été reçu. Nous vous répondrons dans les plus brefs délais.</p>'
                        . '<p style="font-family:Arial,sans-serif;font-size:15px;">Pour toute urgence, appelez directement le <strong><a href="tel:+33674039694">06 74 03 96 94</a></strong>.</p>'
                        . '<p style="font-family:Arial,sans-serif;font-size:15px;color:#888;">L\'équipe ZenCAR Marseille</p>'
                    );

                $mailer->send($clientEmail);
            } catch (\Exception $e) {
                // Ne pas bloquer si l'email échoue — le message est déjà en BDD
            }

            $this->addFlash('success', 'Votre message a bien été envoyé. Nous vous répondrons rapidement.');
            return $this->redirectToRoute('app_contact');
        }

        return $this->render('contact.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/', name: 'app_home', methods: ['GET', 'POST'])]
    public function index(Request $request, SmsNotifier $smsNotifier, PhoneNormalizerService $phoneNormalizer, ForfaitRepository $forfaitRepo): Response
    {
        // Création d'une nouvelle entité Reservation (vide)
        $reservation = new Reservation();

        // Création du formulaire lié à cette entité
        $form = $this->createForm(ReservationType::class, $reservation);
        $form->handleRequest($request);

        // Fusion des champs date + heure avant validation
        if ($form->isSubmitted() && $form->isValid()) {
            $date  = $form->get('dateDepart')->getData();   // peut être null
            $heure = $form->get('heureDepart')->getData();  // peut être null

            if ($fusion = ReservationCreator::fusionnerDateHeure($date, $heure)) {
                $reservation->setDateHeureDepart($fusion);
            }
            // 2) Récupère les champs non mappés (Tab3)
            $prenom      = (string) $request->request->get('prenom', '');
            // priorité au numéro normalisé, sinon brut
            $clientPhone = $request->request->get('fullPhone')
                ?? $request->request->get('guestPhone')
                ?? $request->request->get('clientPhone')
                ?? null;
            $clientPhone = $phoneNormalizer->normalize($clientPhone, 'FR');

            // Sans numéro validé par code SMS côté serveur : ni réservation ni SMS (audit #2)
            if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_REGULATEUR')) {
                if (($verifie = $this->telephoneVerifie->numero()) === null) {
                    $this->addFlash('error', 'Merci de valider votre numéro avec le code reçu par SMS.');
                    return $this->redirectToRoute($request->attributes->get('_route'));
                }
                $clientPhone = $verifie;
                $this->telephoneVerifie->oublier();
            }


            // Prix recalculé par le serveur (audit #1)
            if ($erreur = $this->recalculPrix->appliquer($reservation)) {
                $this->addFlash('error', $erreur);
                return $this->redirectToRoute($request->attributes->get('_route'));
            }

            $this->creator->enregistrer($reservation);
            $smsNotifier->notifyReservation($reservation, $clientPhone, $prenom);

            // ✅ Redirection vers la page succès AVEC ID
            $this->access->grant($reservation->getId());
            return $this->redirect($this->access->url('reservation_success_with_id', $reservation->getId()));
        }

        // Affichage du formulaire
        return $this->render('home.html.twig', [
            'form'     => $form->createView(),
            'vehicles' => $this->tarification->categoriesProposees(),
            'forfaits' => $forfaitRepo->findActifs($this->entrepriseCourante->get()),
        ]);
    }
#[Route('/api/get-here-key', name: 'api_get_here_key', methods: ['GET'])]
    public function getHereKey(): JsonResponse
    {
        return $this->json([
            'key' => $this->getParameter('here_api_key')
        ]);
    }

    // ✅ AJOUT : page succès qui reçoit l'ID et passe l'entité au template

    #[Route('/reservation/{id}/success', name: 'reservation_success_with_id', methods: ['GET'])]
    public function reservationSuccessWithId(
        int $id,                            // ID de la réservation à afficher
        Request $request,
        ReservationRepository $repo         // Repository pour la charger depuis la BDD
    ): Response {
        // On charge la réservation correspondante
        $reservation = $repo->find($id);

        // Lien protégé : même session, jeton ?t= valide, ou admin
        if (!$reservation || !$this->access->isAllowed($request, $id)) {
            return $this->redirectToRoute('app_home');
        }

        // On passe l'entité au template pour affichage
        return $this->render('reservation/success.html.twig', [
            'reservation' => $reservation,  // Dans Twig => {{ reservation.id }}, etc.
            'pdf_url'     => $this->access->url('reservation_pdf', $id),
        ]);
    }
}
