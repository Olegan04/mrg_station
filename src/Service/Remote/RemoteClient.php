<?php

namespace App\Service\Remote;

/**
 * HTTP-клиент к серверу mgr.imces.ru (Basic auth).
 * Использует cURL, при его отсутствии — file_get_contents с контекстом.
 */
class RemoteClient
{
    private array $cfg;

    public function __construct(array $remoteCfg)
    {
        $this->cfg = $remoteCfg;
    }

    /**
     * GET относительного пути на сервере.
     * @return array{code:int, body:string, error:string}
     */
    public function get(string $path): array
    {
        $url = rtrim($this->cfg['base_url'], '/') . '/' . ltrim($path, '/');
        $auth = $this->cfg['user'] . ':' . $this->cfg['password'];
        $timeout = (int)($this->cfg['timeout'] ?? 60);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_USERPWD        => $auth,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_FOLLOWLOCATION => true,
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
            return ['code' => $code, 'body' => (string)$body, 'error' => $err];
        }

        $ctx = stream_context_create(['http' => [
            'method'  => 'GET',
            'header'  => 'Authorization: Basic ' . base64_encode($auth) . "\r\n",
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        $code = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $code = (int)$m[1];
            }
        }
        return ['code' => $code, 'body' => (string)$body, 'error' => $body === false ? 'file_get_contents failed' : ''];
    }

    public function downloadTo(string $path, string $localFile): bool
    {
        $r = $this->get($path);
        if ($r['code'] !== 200) {
            return false;
        }
        return file_put_contents($localFile, $r['body']) !== false;
    }
}
