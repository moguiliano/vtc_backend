<?php

namespace App\Tests\Service;

use App\Service\TelephoneVerifie;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Numéro validé par code SMS, retenu côté serveur (audit #2).
 */
class TelephoneVerifieTest extends TestCase
{
    private Session $session;

    private function service(): TelephoneVerifie
    {
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);

        return new TelephoneVerifie($stack);
    }

    public function testRienTantQueRienNEstVerifie(): void
    {
        $this->assertNull($this->service()->numero());
    }

    public function testNumeroRetenuPuisOublie(): void
    {
        $t = $this->service();
        $t->marquer('+33612345678');
        $this->assertSame('+33612345678', $t->numero());

        $t->oublier();
        $this->assertNull($t->numero());
    }

    public function testExpireApres30Minutes(): void
    {
        $t = $this->service();
        $this->session->set('otp_telephone_verifie', ['tel' => '+33612345678', 'at' => time() - 1801]);

        $this->assertNull($t->numero());
    }
}
