<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Se souvient, côté serveur, du numéro dont le visiteur a tapé le bon code SMS (audit #2).
 * Le navigateur ne peut plus « dire » que le code est bon : seule la session le sait.
 * Valable 30 minutes, pour ce navigateur seulement.
 */
class TelephoneVerifie
{
    private const CLE    = 'otp_telephone_verifie';
    private const DUREE  = 1800; // 30 min

    public function __construct(private RequestStack $requestStack) {}

    public function marquer(string $telephoneE164): void
    {
        $this->requestStack->getSession()->set(self::CLE, [
            'tel' => $telephoneE164,
            'at'  => time(),
        ]);
    }

    /** Numéro vérifié (E.164) encore valable, sinon null. */
    public function numero(): ?string
    {
        $session = $this->requestStack->getSession();
        $valeur  = $session->get(self::CLE);
        if (!is_array($valeur) || !isset($valeur['tel'], $valeur['at'])) {
            return null;
        }
        if (time() - (int) $valeur['at'] > self::DUREE) {
            $session->remove(self::CLE);
            return null;
        }

        return (string) $valeur['tel'];
    }

    /** À appeler une fois la réservation confirmée : un code ne sert qu'à une réservation. */
    public function oublier(): void
    {
        $this->requestStack->getSession()->remove(self::CLE);
    }
}
