<?php

namespace App\Controller;

use App\Service\OtpService;
use App\Service\PhoneNormalizerService;
use App\Service\TelephoneVerifie;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Annotation\Route;

class OtpController extends AbstractController
{
    public function __construct(
        private OtpService $otpService,
        private PhoneNormalizerService $phoneNormalizer,
        private TelephoneVerifie $telephoneVerifie,
        private RateLimiterFactory $otpEnvoiLimiter,
    ) {}

    #[Route('/otp/send', name: 'otp_send', methods: ['POST'])]
    public function send(Request $request): JsonResponse
    {
        $rawPhone    = trim((string) $request->request->get('phone', ''));
        $countryCode = trim((string) $request->request->get('countryCode', ''));
        $guestPhone  = trim((string) $request->request->get('guestPhone', ''));

        $to = $this->phoneNormalizer->fromParts($rawPhone, $countryCode, $guestPhone);
        if (!$to) {
            return $this->json(['status' => 'error', 'error' => 'PHONE_INVALID'], 400);
        }

        // Pays autorisé ? (D-110) — vérifié avant de compter l'essai
        if (!$this->otpService->indicatifAutorise($to)) {
            return $this->json([
                'status'  => 'error',
                'error'   => 'COUNTRY_NOT_ALLOWED',
                'message' => 'Nous ne pouvons pas envoyer de SMS vers ce pays. Appelez-nous au 06 74 03 96 94.',
            ], 400);
        }

        // 5 envois par heure et par adresse IP (audit #2)
        $limite = $this->otpEnvoiLimiter->create($request->getClientIp() ?? 'inconnue')->consume();
        if (!$limite->isAccepted()) {
            return $this->json([
                'status'  => 'error',
                'error'   => 'TOO_MANY_REQUESTS',
                'message' => 'Trop de demandes de code. Réessayez plus tard ou appelez-nous au 06 74 03 96 94.',
            ], 429);
        }

        $result = $this->otpService->sendOtp($to);

        return match ($result['status']) {
            'sent'     => $this->json(['status' => 'sent', 'expiresIn' => $result['expiresIn']]),
            'cooldown' => $this->json(['status' => 'sent', 'cooldown' => $result['cooldown']]),
            default    => $this->json(['status' => 'error', 'message' => 'Envoi du code impossible pour le moment.'], 500),
        };
    }

    #[Route('/otp/verify', name: 'otp_verify', methods: ['POST'])]
    public function verify(Request $request): JsonResponse
    {
        $rawPhone    = trim((string) $request->request->get('phone', ''));
        $countryCode = trim((string) $request->request->get('countryCode', ''));
        $guestPhone  = trim((string) $request->request->get('guestPhone', ''));
        $code        = trim((string) $request->request->get('code', ''));

        $to = $this->phoneNormalizer->fromParts($rawPhone, $countryCode, $guestPhone);
        if (!$to || $code === '') {
            return $this->json(['valid' => false, 'error' => 'INPUT_MISSING'], 400);
        }

        $result = $this->otpService->verifyCode($to, $code);

        // Le serveur retient le numéro vérifié : la confirmation l'exigera (audit #2)
        if ($result['valid'] ?? false) {
            $this->telephoneVerifie->marquer($to);
        }

        $status = ($result['valid'] ?? false) ? 200 : 400;
        if (($result['error'] ?? '') === 'TOO_MANY_ATTEMPTS') {
            $status = 429;
        }

        return $this->json($result, $status);
    }
}
