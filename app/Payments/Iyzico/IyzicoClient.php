<?php

namespace App\Payments\Iyzico;

use App\Payments\PaymentProviderError;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Signed HTTP calls to iyzico (docs.iyzico.com, HMACSHA256 auth, "IYZWSv2"):
 *   signature = hex(hmac_sha256(randomKey + uriPath + body, secretKey))
 *   Authorization: IYZWSv2 base64("apiKey:{key}&randomKey:{rnd}&signature:{signature}")
 * The body is encoded once and the same bytes are signed and sent.
 */
final class IyzicoClient
{
    private readonly Closure $randomKey;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $secretKey,
        private readonly string $baseUrl,
        ?Closure $randomKey = null,
    ) {
        $this->randomKey = $randomKey ?? fn (): string => (string) random_int(100_000_000, 999_999_999).hrtime(true);
    }

    public static function fromConfig(): self
    {
        $config = config('payments.iyzico');

        return new self((string) $config['api_key'], (string) $config['secret_key'], rtrim((string) $config['base_url'], '/'));
    }

    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $body): array
    {
        return $this->request('POST', $path, $body);
    }

    public function put(string $path, array $body): array
    {
        return $this->request('PUT', $path, $body);
    }

    public function delete(string $path, array $body): array
    {
        return $this->request('DELETE', $path, $body);
    }

    /** @return array<string, mixed> the decoded success response */
    public function request(string $method, string $path, ?array $body = null): array
    {
        $json = $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $random = ($this->randomKey)();
        $signature = hash_hmac('sha256', $random.$path.$json, $this->secretKey);

        $pending = Http::withHeaders([
            'Authorization' => 'IYZWSv2 '.base64_encode("apiKey:{$this->apiKey}&randomKey:{$random}&signature:{$signature}"),
            'x-iyzi-rnd' => $random,
            'Accept' => 'application/json',
        ])->timeout(30);

        if ($json !== '') {
            $pending = $pending->withBody($json, 'application/json');
        }

        try {
            $response = $pending->send($method, $this->baseUrl.$path);
        } catch (ConnectionException $e) {
            throw new PaymentProviderError('iyzico could not be reached.', 'connection', true, $e);
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new PaymentProviderError("iyzico answered HTTP {$response->status()}.", 'http_'.$response->status(), $response->serverError());
        }

        if (($data['status'] ?? null) !== 'success') {
            throw new PaymentProviderError(
                (string) ($data['errorMessage'] ?? "iyzico answered HTTP {$response->status()}."),
                (string) ($data['errorCode'] ?? 'http_'.$response->status()),
                $response->serverError() || (bool) ($data['retryable'] ?? false),
                payload: $data,
            );
        }

        return $data;
    }
}
