<?php

declare(strict_types=1);

namespace Tests\Support\Ssr;

use PHPUnit\Framework\Assert;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Le VRAI serveur SSR du site invité (ADR 005) : le bundle de `resources/js/guest.tsx` est compilé pour le test (port libre
 * de 127.0.0.1 écrit dans le bundle, dossier jetable) puis lancé avec Node, comme `inertia:start-ssr` le ferait en
 * production. Rien n'est partagé avec `bootstrap/ssr-guest` ni avec la pile Docker (port 13715).
 *
 * Node et pnpm sont déjà requis par `pnpm build` (que les tests Feature exigent). Aucun binaire : le test échoue, il ne saute pas.
 */
final class GuestSsrServer
{
    private ?Process $process = null;

    private function __construct(public readonly string $directory, public readonly int $port) {}

    public static function build(): self
    {
        $vite = base_path('node_modules/.bin/vp');
        Assert::assertFileExists($vite, 'Run pnpm install first.');

        $port = self::freePort();
        $directory = base_path('bootstrap/ssr-test-'.bin2hex(random_bytes(5)));

        $build = new Process(
            [$vite, 'build', '--ssr', 'resources/js/guest.tsx', '--outDir', $directory],
            base_path(),
            ['INERTIA_SSR_PORT' => (string) $port, 'INERTIA_SSR_HOST' => '127.0.0.1'],
            timeout: 120,
        );
        $build->run();

        if (! $build->isSuccessful() || ! is_file($directory.'/guest.js')) {
            throw new RuntimeException("Guest SSR bundle build failed:\n".$build->getOutput().$build->getErrorOutput());
        }

        return new self($directory, $port);
    }

    public function bundle(): string
    {
        return $this->directory.'/guest.js';
    }

    public function url(): string
    {
        return 'http://127.0.0.1:'.$this->port;
    }

    public function start(): void
    {
        $node = (new ExecutableFinder)->find('node');
        Assert::assertNotNull($node, 'node is needed to run the SSR server.');

        $this->process = new Process([$node, $this->bundle()], base_path());
        $this->process->setTimeout(null);
        $this->process->start();

        $deadline = microtime(true) + 20;

        while (microtime(true) < $deadline) {
            if (! $this->process->isRunning()) {
                throw new RuntimeException("SSR server exited early:\n".$this->process->getOutput().$this->process->getErrorOutput());
            }

            $socket = @fsockopen('127.0.0.1', $this->port, $errorCode, $errorMessage, 0.2);

            if ($socket !== false) {
                fclose($socket);

                return;
            }

            usleep(100_000);
        }

        throw new RuntimeException("SSR server did not listen on {$this->port}:\n".$this->process->getOutput().$this->process->getErrorOutput());
    }

    public function stop(): void
    {
        if ($this->process?->isRunning()) {
            $this->process->stop(5, SIGTERM);
        }

        $this->process = null;

        if (is_dir($this->directory)) {
            self::removeDirectory($this->directory);
        }
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);

        if ($socket === false) {
            throw new RuntimeException("No free port: {$errorMessage}");
        }

        $port = (int) parse_url((string) stream_socket_get_name($socket, false), PHP_URL_PORT);
        fclose($socket);

        return $port;
    }

    private static function removeDirectory(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory.'/'.$entry;
            is_dir($path) && ! is_link($path) ? self::removeDirectory($path) : @unlink($path);
        }

        @rmdir($directory);
    }
}
