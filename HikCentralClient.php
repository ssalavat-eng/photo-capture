<?php

namespace myClass;

use Exception;
use stdClass;

class HikCentralClient
{
    private $host;
    private $appKey;
    private $appSecret;

    public function __construct($host, string $appKey, string $appSecret)
    {
        $this->appKey = $appKey;
        $this->appSecret = $appSecret;
        if (is_array($host)) {
            $liveHost = $this->getLiveHost($host);
            if (!$liveHost) {
                throw new Exception("None of the provided HikCentral hosts are reachable.");
            }
            $this->host = $liveHost;
        } else {
            $this->host = $this->normalizeHost($host);
        }
    }

    /**
     * Normalizes an IP:port string into a full HTTPS URI.
     */
    private function normalizeHost(string $host): string
    {
        $host = trim($host, " \t\n\r\0\x0B/");

        // Strip http:// or https:// if manually passed
        $hostWithoutScheme = preg_replace('/^https?:\/\//i', '', $host);

        // Prepend https:// required by HikCentral Artemis HTTPS endpoint
        return 'https://' . $hostWithoutScheme;
    }

    /**
     * Iterates through candidate hosts and returns the first reachable active host.
     */
    public function getLiveHost(array $candidateHosts): ?string
    {
        foreach ($candidateHosts as $candidate) {
            $normalizedCandidate = $this->normalizeHost($candidate);
            if ($this->checkHost($normalizedCandidate)) {
                return $normalizedCandidate;
            }
        }
        return null;
    }

    /**
     * Tests if a specific candidate host is active and responding to API requests.
     */
    public function checkHost(string $candidateHost, int $timeoutSeconds = 3): bool
    {
        $candidateHost = $this->normalizeHost($candidateHost);
        $uri = '/artemis/api/common/v1/version';
        $body = json_encode(new stdClass());

        $response = $this->sendRequest('POST', $uri, $body, $candidateHost, $timeoutSeconds);
        if (empty($response)) {
            return false; // Connection failed or timed out
        }

        $data = json_decode($response, true);

        // Verify Artemis API success code and presence of HikCentral payload
        return isset($data['code'])
            && (string)$data['code'] === '0'
            && (isset($data['data']['produceName']) || isset($data['data']['apiVersion']));
    }

    /**
     * Retrieves raw image binary data for a specific student ID (personId or personCode).
     */
    public function getStudentPhotoBinary(string $studentId): ?string
    {
        // 1. Get Person details / Picture URL from HikCentral
        $uri = '/artemis/api/resource/v1/person/personCode/personInfo';
        $body = json_encode(['personCode' => $studentId]);

        $response = $this->sendRequest('POST', $uri, $body);

        $data = json_decode($response, true);

        if (!isset($data['data']['personPhoto']['picUri']) || empty($data['data']['personPhoto']['picUri']) || $data['data']['personPhoto']['picUri'] === '') {
            return null; // Student photo not found in HikCentral
        }

        $picUri = $data['data']['personPhoto']['picUri'];
        $personId =$data['data']['personId'];

        // 2. Fetch the actual image binary stream using the returned URI
        return $this->downloadPhotoBinary($personId,$picUri);
    }

    /**
     * Generates HMAC-SHA256 signature required by HikCentral Artemis API
     */
    private function generateSignature(string $method, string $uri, array $headers): string
    {
        $stringToSign = strtoupper($method) . "\n"
            . ($headers['Accept'] ?? '') . "\n"
            . ($headers['Content-Type'] ?? '') . "\n"
            . "x-ca-key:" . $this->appKey . "\n"
            . "x-ca-timestamp:" . $headers['x-ca-timestamp'] . "\n"
            . $uri;

        return base64_encode(hash_hmac('sha256', $stringToSign, $this->appSecret, true));
    }

    private function sendRequest(string $method, string $uri, string $body = '', ?string $targetHost = null, int $timeout = 30): string
    {
        $host = $this->normalizeHost($targetHost ?? $this->host);
        $timestamp = (string) round(microtime(true) * 1000); // Unix timestamp in milliseconds

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json;charset=UTF-8',
            'x-ca-key' => $this->appKey,
            'x-ca-timestamp' => $timestamp
        ];

        $signature = $this->generateSignature($method, $uri, $headers);
        $headers['x-ca-signature'] = $signature;
        $headers['x-ca-signature-headers'] = 'x-ca-key,x-ca-timestamp';

        $formattedHeaders = [];
        foreach ($headers as $k => $v) {
            $formattedHeaders[] = "{$k}: {$v}";
        }
        $ch = curl_init($host . $uri);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $formattedHeaders);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout); // Fast fail on connection attempt
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Bypass if self-signed SSL on HikCentral
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false); // Bypass if self-signed SSL on HikCentral

        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            error_log('HikCentral cURL Error (' . $host . '): ' . curl_error($ch));
            curl_close($ch);
            return '';
        }
        curl_close($ch);

        return $response;
    }

    private function downloadPhotoBinary(int $personId, string $picUri): string
    {
        $uri = '/artemis/api/resource/v1/person/picture_data';
        $body = json_encode(['personId' => "$personId", 'picUri'=> $picUri]);

        $rawResponse = $this->sendRequest('POST', $uri, $body);

        if (empty($rawResponse)) {
            return 'null';
        }

        $rawResponse = trim($rawResponse, " \t\n\r\0\x0B\"'");

        // 2. Extract base64 payload after "base64,"
        if (strpos($rawResponse, 'base64,') !== false) {
            $base64Parts = explode('base64,', $rawResponse);
            $base64String = $base64Parts[1];
        } else {
            $base64String = $rawResponse;
        }

        // 3. Decode string directly into binary JPEG format
        $binary = base64_decode($base64String);

        return $binary ?: 'null';
    }

    /**
     * Uploads a base64 encoded image to a specific student (personCode).
     */
    public function uploadStudentPhoto(string $studentId, string $base64Image): bool
    {
        // 1. Get the internal personId from HikCentral using the studentId (personCode)
        $infoUri = '/artemis/api/resource/v1/person/personCode/personInfo';
        $infoBody = json_encode(['personCode' => $studentId]);

        $responseJson = $this->sendRequest('POST', $infoUri, $infoBody);
        $data = json_decode($responseJson, true);

        if (!isset($data['data']['personId'])) {
            error_log("HikCentral: Could not find personId for student: {$studentId}");
            return false;
        }

        $personId = (string)$data['data']['personId'];

        // 2. Upload the face image via the Artemis face/single/add endpoint
        $uploadUri = '/artemis/api/resource/v1/person/face/update';
        $uploadBody = json_encode([
            'personId' => $personId,
            'faceData' => $base64Image
        ]);

        $responseJson = $this->sendRequest('POST', $uploadUri, $uploadBody);
        $uploadResponse = json_decode($responseJson, true);

        // HikCentral Artemis API typically returns '0' as a success code
        if (isset($uploadResponse['code']) && $uploadResponse['code'] === '0') {
            return true;
        }

        error_log("HikCentral upload failed for {$studentId}: " . json_encode($uploadResponse));
        return false;
    }
}

