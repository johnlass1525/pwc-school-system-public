<?php

namespace App\Modules\HR\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class FutronicScanner
{
    private const BASE_URL = 'http://127.0.0.1:8090';

    private const FRAME_BYTES = 320 * 480;

    private const MIN_MATCH_SCORE = 40;

    public static function isLocalWorkstation(?string $address): bool
    {
        return in_array($address, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true);
    }

    public function capture(): string
    {
        $response = Cache::lock('hr:futronic-capture', 15)->get(fn (): Response => $this->send('/api/capture'));
        if ($response === false) {
            throw ValidationException::withMessages(['card_code' => 'The fingerprint scanner is busy. Try again in a moment.']);
        }

        $fingerprint = $response->json('templateBase64');
        $frame = is_string($fingerprint) ? base64_decode($fingerprint, strict: true) : false;
        if ($response->json('errorCode') !== 0 || $frame === false || strlen($frame) !== self::FRAME_BYTES) {
            throw ValidationException::withMessages(['card_code' => 'The scanner could not capture a fingerprint. Place a finger on the scanner and try again.']);
        }

        return $fingerprint;
    }

    public function matches(
        #[SensitiveParameter] string $enrolledFingerprint,
        #[SensitiveParameter] string $liveFingerprint,
    ): bool {
        $response = $this->send('/api/match', ['template1' => $enrolledFingerprint, 'template2' => $liveFingerprint]);
        $score = $response->json('score');

        return is_numeric($score) && (float) $score >= self::MIN_MATCH_SCORE;
    }

    private function send(string $path, #[SensitiveParameter] array $payload = []): Response
    {
        try {
            $response = Http::acceptJson()->connectTimeout(2)->timeout(10)->withoutRedirecting()
                ->post(self::BASE_URL.$path, $payload);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['card_code' => 'The Futronic service did not respond. Check the service and scanner on this PC.']);
        }

        if (! $response->successful() && ($path !== '/api/capture' || $response->status() !== 400)) {
            throw ValidationException::withMessages(['card_code' => 'The Futronic service could not process the scan.']);
        }

        return $response;
    }
}
