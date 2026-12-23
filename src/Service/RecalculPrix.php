<?php

namespace App\Service;

use App\Entity\Reservation;

/**
 * Le serveur refait le calcul du prix d'une réservation publique (audit #1).
 * Le navigateur envoie prix, distance et durée dans des champs cachés : on ne les croit plus.
 * On recalcule à partir des adresses, de l'arrêt, du véhicule et de l'heure de la course.
 */
class RecalculPrix
{
    public function __construct(
        private HereMapsService $hereMaps,
        private Tarification $tarification,
    ) {}

    /**
     * Remplace prix, distance et durée par les valeurs du serveur.
     *
     * @return string|null message d'erreur pour le client, ou null si tout va bien
     */
    public function appliquer(Reservation $reservation): ?string
    {
        $depart  = trim((string) $reservation->getDepart());
        $arrivee = trim((string) $reservation->getArrivee());
        $arret   = $reservation->getStopOption() ? trim((string) $reservation->getStopLieu()) : '';

        if ($depart === '' || $arrivee === '' || ($reservation->getStopOption() && $arret === '')) {
            return 'Merci de renseigner le départ, l\'arrivée et l\'arrêt éventuel.';
        }

        $trajet = $this->hereMaps->getDistanceAndDurationWithStop($depart, $arrivee, $arret !== '' ? $arret : null);
        if (isset($trajet['error']) || !isset($trajet['distance_km'], $trajet['duration_min'])) {
            return 'Impossible de calculer ce trajet. Vérifiez les adresses ou appelez-nous au 06 74 03 96 94.';
        }

        $prix     = $this->tarification->estimerToutesCategories((float) $trajet['distance_km'], self::heureDeLaCourse($reservation));
        $vehicule = (string) $reservation->getTypeVehicule();
        if (!isset($prix[$vehicule])) {
            return 'Merci de sélectionner un type de véhicule.';
        }

        $reservation->setDistance(round((float) $trajet['distance_km'], 2));
        $reservation->setDuree((int) round((float) $trajet['duration_min']));
        $reservation->setPrix($prix[$vehicule]['prix_total']);

        return null;
    }

    /** Heure de départ choisie (pour la majoration de nuit) ; course immédiate = heure actuelle à Marseille. */
    public static function heureDeLaCourse(Reservation $reservation): int
    {
        $date = $reservation->getDateHeureDepart();
        if ($date !== null) {
            return (int) $date->format('G');
        }

        return (int) (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('G');
    }
}
