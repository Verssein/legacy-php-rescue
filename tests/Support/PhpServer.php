<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/** Runs a document root on PHP's built-in server, with several workers so requests really overlap. */
final class PhpServer
{
    /** @var resource */
    private $process;

    public readonly string $url;

    /** @param array<string, string> $env */
    public function __construct(string $script, array $env = [])
    {
        $port = self::freePort();
        $this->url = "http://127.0.0.1:$port";
        $log = sys_get_temp_dir() . '/legacy-php-rescue-server.log';
        $target = is_dir($script) ? ['-t', $script] : [$script];
        $process = proc_open(
            ['setsid', PHP_BINARY, '-d', 'display_errors=1', '-S', "127.0.0.1:$port", ...$target],
            [['file', '/dev/null', 'r'], ['file', $log, 'a'], ['file', $log, 'a']],
            $pipes,
            null,
            ['PHP_CLI_SERVER_WORKERS' => '8'] + $env + getenv()
        );
        if ($process === false) {
            throw new RuntimeException('Could not start the PHP server.');
        }
        $this->process = $process;
        register_shutdown_function($this->stop(...));
        $this->waitUntilReady($port);
    }

    private function stop(): void
    {
        // A negative pid signals the whole process group, workers included.
        posix_kill(-proc_get_status($this->process)['pid'], SIGKILL);
        proc_close($this->process);
    }

    private function waitUntilReady(int $port): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $socket = @fsockopen('127.0.0.1', $port);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(50_000);
        }
        throw new RuntimeException("The PHP server did not open port $port.");
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('No free port.');
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr((string) strrchr($name, ':'), 1);
    }
}
