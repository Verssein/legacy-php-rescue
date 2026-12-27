<?php

declare(strict_types=1);

namespace Tests\Support;

use CurlHandle;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/** One signed-in person: keeps cookies, reads forms the way a browser does and submits them. */
final class Browser
{
    /** @var non-empty-string */
    private string $cookieFile;

    public function __construct(private readonly string $baseUrl)
    {
        $file = tempnam(sys_get_temp_dir(), 'rescue-cookies-');
        if ($file === false) {
            throw new RuntimeException('Could not create the cookie file.');
        }
        $this->cookieFile = $file;
        // Not in a destructor: a request may still need the cookies after its Browser is gone.
        register_shutdown_function(static fn () => @unlink($file));
    }

    public function login(string $username, string $password = 'demo-only'): Response
    {
        return $this->post('/login.php', ['username' => $username, 'password' => $password]
            + $this->hiddenFields('/login.php'));
    }

    public function get(string $path): Response
    {
        return self::execute($this->request($path));
    }

    /** @param array<string, mixed> $fields */
    public function post(string $path, array $fields): Response
    {
        return self::execute($this->request($path, $fields));
    }

    /**
     * Hidden inputs of the form on a page: what a browser would send back without the user seeing it.
     *
     * @return array<string, string>
     */
    public function hiddenFields(string $path): array
    {
        $page = new DOMDocument();
        @$page->loadHTML($this->get($path)->body);
        $fields = [];
        foreach ((new DOMXPath($page))->query('//form//input[@type="hidden"]') ?: [] as $input) {
            if ($input instanceof DOMElement) {
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }

        return $fields;
    }

    /** @param array<string, mixed>|null $fields */
    public function request(string $path, ?array $fields = null): CurlHandle
    {
        $curl = curl_init($this->baseUrl . $path);
        if ($curl === false) {
            throw new RuntimeException('curl_init failed.');
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_TIMEOUT => 20,
        ]);
        if ($fields !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($fields));
        }

        return $curl;
    }

    private static function execute(CurlHandle $request): Response
    {
        curl_exec($request);

        return self::toResponse($request);
    }

    private static function toResponse(CurlHandle $request): Response
    {
        if (curl_errno($request) !== 0) {
            throw new RuntimeException('HTTP request failed: ' . curl_error($request));
        }

        return new Response(
            curl_getinfo($request, CURLINFO_RESPONSE_CODE),
            (string) curl_multi_getcontent($request),
            (string) curl_getinfo($request, CURLINFO_REDIRECT_URL)
        );
    }

    /**
     * Starts the requests one by one, moving on only when $isWaiting says that the ones already
     * started are held up in the database. Then calls $release and collects every response.
     *
     * @param list<CurlHandle> $requests
     * @param callable(int): bool $isWaiting receives the number of requests started so far
     * @param callable(): void $release
     * @return list<Response>
     */
    public static function overlap(array $requests, callable $isWaiting, callable $release): array
    {
        $multi = curl_multi_init();
        foreach ($requests as $index => $request) {
            curl_multi_add_handle($multi, $request);
            $deadline = microtime(true) + 10;
            do {
                curl_multi_exec($multi, $running);
                curl_multi_select($multi, 0.02);
                if (microtime(true) > $deadline) {
                    throw new RuntimeException('The requests never overlapped.');
                }
            } while (!$isWaiting($index + 1));
        }
        $release();
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.02);
        } while ($running > 0);

        return array_map(self::toResponse(...), $requests);
    }
}
