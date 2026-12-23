<?php

namespace App\Tests\Service;

use App\Entity\Reservation;
use App\Service\HereMapsService;
use App\Service\RecalculPrix;
use App\Service\Tarification;
use PHPUnit\Framework\TestCase;

/**
 * Prix recalculé par le serveur (audit #1) : le prix envoyé par le navigateur est ignoré.
 */
class RecalculPrixTest extends TestCase
{
    private function reservation(): Reservation
    {
        return (new Reservation())
            ->setDepart('Gare Saint-Charles, Marseille')
            ->setArrivee('Aéroport Marseille Provence')
            ->setStopOption(false)
            ->setTypeVehicule('eco_berline')
            ->setDateHeureDepart(new \DateTime('2026-12-24 10:30'))
            ->setPrix(1.0)       // prix « décollé » par un petit malin
            ->setDistance(0.5);
    }

    private function service(array $trajet, array $prix, ?int &$heureVue = null): RecalculPrix
    {
        $here = $this->createMock(HereMapsService::class);
        $here->method('getDistanceAndDurationWithStop')->willReturn($trajet);

        $tarif = $this->createMock(Tarification::class);
        $tarif->method('estimerToutesCategories')->willReturnCallback(
            function (float $km, int $heure) use ($prix, &$heureVue) { $heureVue = $heure; return $prix; }
        );

        return new RecalculPrix($here, $tarif);
    }

    public function testLePrixDuNavigateurEstRemplace(): void
    {
        $r = $this->reservation();
        $heure = null;
        $erreur = $this->service(
            ['distance_km' => 27.234, 'duration_min' => 24.6],
            ['eco_berline' => ['prix_total' => 81.47, 'majoration_nuit' => false]],
            $heure,
        )->appliquer($r);

        $this->assertNull($erreur);
        $this->assertSame(81.47, $r->getPrix());
        $this->assertSame(27.23, $r->getDistance());
        $this->assertSame(25, $r->getDuree());
        $this->assertSame(10, $heure, 'heure de la course, pas heure actuelle');
    }

    public function testVehiculeInconnuRefuse(): void
    {
        $r = $this->reservation()->setTypeVehicule('limousine');
        $erreur = $this->service(
            ['distance_km' => 10, 'duration_min' => 12],
            ['eco_berline' => ['prix_total' => 40.0, 'majoration_nuit' => false]],
        )->appliquer($r);

        $this->assertNotNull($erreur);
        $this->assertSame(1.0, $r->getPrix(), 'rien n\'est modifié');
    }

    public function testTrajetIntrouvableRefuse(): void
    {
        $erreur = $this->service(['error' => 'Adresse introuvable'], [])->appliquer($this->reservation());
        $this->assertNotNull($erreur);
    }

    public function testArretCocheSansAdresseRefuse(): void
    {
        $r = $this->reservation()->setStopOption(true)->setStopLieu('');
        $this->assertNotNull($this->service(['distance_km' => 10, 'duration_min' => 12], [])->appliquer($r));
    }
}
