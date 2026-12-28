<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BiometricPunchPushService
{
    /**
     * Push or update a single day's first/last punch on the remote Biometric Server.
     *
     * @return array{success: bool, message: string, http_status: ?int, data: ?array}
     */
    public function pushDayPunch(
        string $empCode,
        string $date,
        ?string $firstTime,
        ?string $lastTime = null,
        string $terminalAlias = 'MANUAL_ENTRY'
    ): array {
        if (empty($firstTime) && empty($lastTime)) {
            return [
                'success' => false,
                'message' => 'At least one check-in or check-out time is required to push to the Biometric Server.',
                'http_status' => 422,
                'data' => null,
            ];
        }

        $apiUrl = config('services.biometric.update_punches_url', 'http://103.25.129.247/prac1111/attt/update_day_punches_api.php');

        $postData = array_filter([
            'emp_code' => trim($empCode),
            'date' => $date,
            'first_time' => $firstTime,
            'last_time' => $lastTime,
            'terminal_alias' => $terminalAlias,
        ], fn ($val) => $val !== null && $val !== '');

        try {
            $response = Http::asForm()->timeout(15)->post($apiUrl, $postData);
            $responseData = $response->json();
            $isSuccess = $response->successful() && is_array($responseData) && (int) ($responseData['status'] ?? 0) === 1;

            $message = is_array($responseData) && !empty($responseData['message'])
                ? (string) $responseData['message']
                : ($isSuccess
                    ? "Biometric Server updated successfully for {$date}."
                    : "Biometric Server responded with HTTP status {$response->status()}.");

            return [
                'success' => $isSuccess,
                'message' => $message,
                'http_status' => $response->status(),
                'data' => is_array($responseData) ? $responseData : null,
            ];
        } catch (\Throwable $e) {
            Log::error('Exception pushing manual punch to Biometric Server: ' . $e->getMessage(), [
                'url' => $apiUrl,
                'emp_code' => $empCode,
                'date' => $date,
            ]);

            return [
                'success' => false,
                'message' => 'Unable to connect to Biometric Server. Check network/VPN connectivity.',
                'http_status' => 502,
                'data' => null,
            ];
        }
    }
}
