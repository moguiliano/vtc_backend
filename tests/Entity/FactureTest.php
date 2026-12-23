<?php

namespace App\Tests\Entity;

use App\Entity\Facture;
use App\Entity\Reservation;
use PHPUnit\Framework\TestCase;

/**
 * Texte « Réservation liée » de la fiche facture (audit #28 : la fiche plantait
 * pour toute facture liée à une réservation).
 */
class FactureTest extends TestCase
{
    public function testSansReservationAfficheUnTiret(): void
    {
        $this->assertSame('—', (new Facture())->getReservationLibelle());
    }

    public function testAvecReservationAfficheSonNumero(): void
    {
        $reservation = new Reservation();
        (new \ReflectionProperty(Reservation::class, 'id'))->setValue($reservation, 617);

        $facture = (new Facture())->setReservation($reservation);

        $this->assertSame('#617', $facture->getReservationLibelle());
    }
}
