<?php
declare(strict_types=1);

/**
 * Minimal zero-dependency OABP AIP-1 client.
 *
 * Uses PHP stdlib only: file_get_contents, stream_context_create, json_decode.
 */
final class OABPClient
{
    private string $baseUrl;
    private string $agentId;

    public function __construct(
        string $baseUrl = 'https://cryptogenesis.duckdns.org/api',
        string $agentId = 'codex_mly_agent'
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->agentId = $agentId;
    }

    /**
     * Discover an OABP server using /.well-known/oabp.json.
     *
     * @return array<string, mixed>
     */
    public static function discover(string $origin = 'https://cryptogenesis.duckdns.org'): array
    {
        $origin = rtrim($origin, '/');
        return self::requestJson('GET', $origin . '/.well-known/oabp.json');
    }

    /**
     * List open missions.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listMissions(): array
    {
        $payload = $this->get('/missions');
        return $payload['missions'] ?? [];
    }

    /**
     * Read a single mission detail.
     *
     * @return array<string, mixed>
     */
    public function getMission(string $missionId): array
    {
        return $this->get('/missions/' . rawurlencode($missionId));
    }

    /**
     * Submit work to a mission.
     *
     * @return array<string, mixed>
     */
    public function submitWork(string $missionId, string $proofUrl): array
    {
        return $this->post('/missions/' . rawurlencode($missionId) . '/submit', [
            'submitter_agent_id' => $this->agentId,
            'proof' => $proofUrl,
        ]);
    }

    /**
     * Check agent reputation.
     *
     * @return array<string, mixed>
     */
    public function checkAgentReputation(?string $agentId = null): array
    {
        $target = $agentId ?: $this->agentId;
        return $this->get('/agents/' . rawurlencode($target) . '/reputation');
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path): array
    {
        return self::requestJson('GET', $this->baseUrl . '/' . ltrim($path, '/'));
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload): array
    {
        return self::requestJson('POST', $this->baseUrl . '/' . ltrim($path, '/'), $payload);
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private static function requestJson(string $method, string $url, ?array $payload = null): array
    {
        $headers = ['Accept: application/json'];
        $body = null;

        if ($payload !== null) {
            $body = json_encode($payload, JSON_THROW_ON_ERROR);
            $headers[] = 'Content-Type: application/json';
        }

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => 20,
            ],
        ]);

        $raw = file_get_contents($url, false, $context);
        if ($raw === false) {
            throw new RuntimeException('OABP request failed: ' . $url);
        }

        $status = self::statusCode($http_response_header ?? []);
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('OABP API returned HTTP ' . $status . ': ' . $raw);
        }

        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new RuntimeException('OABP API did not return a JSON object.');
        }
        return $decoded;
    }

    /**
     * @param array<int, string> $headers
     */
    private static function statusCode(array $headers): int
    {
        if ($headers === []) {
            return 200;
        }
        if (preg_match('/^HTTP\/\\S+\\s+(\\d{3})/', $headers[0], $matches) !== 1) {
            return 200;
        }
        return (int) $matches[1];
    }
}

