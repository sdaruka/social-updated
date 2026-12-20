<?php

namespace App\Services;

class PhonePeService
{
    private $merchantId;
    private $saltKey;
    private $saltIndex;
    private $env;
    private $baseUrl;

    public function __construct($merchantId, $saltKey, $saltIndex, $env = 'sandbox')
    {
        $this->merchantId = $merchantId;
        $this->saltKey = $saltKey;
        $this->saltIndex = $saltIndex;
        $this->env = $env;
        $this->baseUrl = ($env === 'live' || $env === 'production')
            ? 'https://api.phonepe.com/apis/hermes' 
            : 'https://api-preprod.phonepe.com/apis/pg-sandbox';
    }

    public function getPaymentUrl($data)
    {
        $payload = base64_encode(json_encode($data));
        $checksum = hash('sha256', $payload . "/pg/v1/pay" . $this->saltKey) . '###' . $this->saltIndex;

        $client = new \GuzzleHttp\Client();
        
        try {
            $response = $client->post($this->baseUrl . '/pg/v1/pay', [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'X-VERIFY' => $checksum,
                    'accept' => 'application/json',
                ],
                'json' => ['request' => $payload],
            ]);

            $res = json_decode($response->getBody(), true);

            if (isset($res['success']) && $res['success'] && isset($res['data']['instrumentResponse']['redirectInfo']['url'])) {
                return $res['data']['instrumentResponse']['redirectInfo']['url'];
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('PhonePe Error: ' . $e->getMessage());
        }

        return null;
    }

    public function verifyChecksum($payload, $checksum)
    {
        // For PhonePe server-to-server callback verification
        // Checksum = SHA256(responsePayload + saltKey) + ### + saltIndex
        $generatedChecksum = hash('sha256', $payload . $this->saltKey) . '###' . $this->saltIndex;
        return $generatedChecksum === $checksum;
    }
}
