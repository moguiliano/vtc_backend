<?php

namespace App\Tests\Service;

use App\Service\OtpService;
use App\Service\TwilioService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Pays autorisés pour l'envoi d'un code SMS (D-110, audit #2 : fraude aux SMS surtaxés).
 */
class OtpServiceTest extends TestCase
{
    private const PAYS = ['+33', '+32', '+41', '+352', '+377', '+39', '+34', '+49', '+44', '+31'];

    private function service(array $pays = self::PAYS): OtpService
    {
        return new OtpService(
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(TwilioService::class),
            5, 60, 5,
            $pays,
        );
    }

    public function testFranceEtVoisinsAutorises(): void
    {
        $otp = $this->service();
        foreach (['+33612345678', '+32470123456', '+41791234567', '+352621123456', '+37761234567', '+447911123456'] as $tel) {
            $this->assertTrue($otp->indicatifAutorise($tel), $tel);
        }
    }

    public function testAutresPaysRefuses(): void
    {
        $otp = $this->service();
        foreach (['+12025550123', '+2250701234567', '+882123456', '+35312345678', '+212612345678'] as $tel) {
            $this->assertFalse($otp->indicatifAutorise($tel), $tel);
        }
    }

    public function testPaysRefuseNEnvoieRien(): void
    {
        $twilio = $this->createMock(TwilioService::class);
        $twilio->expects($this->never())->method('sendSms');
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');

        $otp = new OtpService($em, $twilio, 5, 60, 5, self::PAYS);

        $this->assertSame(['status' => 'country'], $otp->sendOtp('+12025550123'));
    }

    public function testListeVideAutoriseTout(): void
    {
        $this->assertTrue($this->service([])->indicatifAutorise('+12025550123'));
    }
}
