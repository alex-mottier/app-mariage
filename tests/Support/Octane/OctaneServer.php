<?php

declare(strict_types=1);

namespace Tests\Support\Octane;

use Composer\InstalledVersions;
use PHPUnit\Framework\Assert;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Un vrai serveur `octane:start --server=frankenphp --workers=1` (binaire FrankenPHP, mode worker) lancé par un test,
 * sur des ports libres de 127.0.0.1, avec sa propre base SQLite fichier et son propre dossier `storage` (variable
 * `LARAVEL_STORAGE_PATH`) : il ne touche ni à la pile Docker (8443), ni à la base de développement, ni au fichier
 * d'état d'un Octane déjà lancé sur ce dépôt.
 *
 * Le worker est celui d'Octane (`vendor/laravel/octane/bin/frankenphp-worker.php`), recopié à la volée avec un seul
 * changement : il crée l'application avec `TestApplicationFactory` (routes d'observation, accès accordé à `demo`).
 * La copie est faite par remplacement de chaîne et échoue si Octane change ce fichier, pour ne pas dériver en silence.
 *
 * Binaire : `frankenphp` du PATH ou de la racine du dépôt (comme Octane). Absent : test sauté, sauf si
 * `FRANKENPHP_REQUIRED=true` (CI : échec). Un seul serveur par processus de test, arrêté en fin de fichier.
 */
final class OctaneServer
{
    private ?Process $process = null;

    private ?Process $watchdog = null;

    /** @var array<string, string> variables d'environnement en plus de celles du serveur (ex. serveur SSR) */
    private array $extraEnvironment = [];

    private function __construct(
        public readonly string $directory,
        public readonly int $port,
        private readonly string $binary,
    ) {}

    /** Chemin du binaire FrankenPHP, ou `null`. */
    public static function binary(): ?string
    {
        return (new ExecutableFinder)->find('frankenphp', null, [base_path()]);
    }

    /**
     * Prépare le serveur : dossiers, worker, Caddyfile. Les ports sont choisis ici, la base est à créer par l'appelant
     * (`databasePath()`) avant `start()`.
     */
    public static function prepare(): self
    {
        $binary = self::binary();
        $required = filter_var(env('FRANKENPHP_REQUIRED', false), FILTER_VALIDATE_BOOLEAN);

        if ($binary === null) {
            $reason = 'FrankenPHP binary not found (PATH or project root): the real-worker tests need it';

            $required ? Assert::fail("{$reason} (FRANKENPHP_REQUIRED=true).") : test()->markTestSkipped($reason);
        }

        self::ensurePublicWorkerScript();

        $directory = sys_get_temp_dir().'/octane-test-'.bin2hex(random_bytes(6));

        foreach (['', '/storage/logs', '/storage/framework/cache', '/storage/framework/sessions', '/storage/framework/views', '/xdg'] as $sub) {
            mkdir($directory.$sub, 0777, true);
        }

        $server = new self($directory, self::freePort(), (string) $binary);
        $server->writeWorkerFiles();

        return $server;
    }

    /** Ajoute des variables d'environnement au serveur (avant `start()`). */
    public function withEnvironment(array $environment): void
    {
        $this->extraEnvironment = [...$this->extraEnvironment, ...$environment];
    }

    public function databasePath(): string
    {
        return $this->directory.'/database.sqlite';
    }

    public function start(): void
    {
        do {
            $adminPort = self::freePort();
        } while ($adminPort === $this->port);

        $this->process = new Process([
            PHP_BINARY, 'artisan', 'octane:start', '--server=frankenphp', '--host=127.0.0.1', "--port={$this->port}",
            "--admin-port={$adminPort}", '--workers=1', '--max-requests=500',
            "--caddyfile={$this->directory}/Caddyfile", '--log-level=ERROR',
        ], base_path(), $this->environment());
        $this->process->setTimeout(null);
        $this->process->start();
        $this->startWatchdog();

        $deadline = microtime(true) + 45;

        while (microtime(true) < $deadline) {
            if (! $this->process->isRunning()) {
                throw new RuntimeException("octane:start exited early.\n".$this->diagnostics());
            }

            $socket = @fsockopen('127.0.0.1', $this->port, $errorCode, $errorMessage, 0.2);

            if ($socket !== false) {
                fclose($socket);

                return;
            }

            usleep(200_000);
        }

        throw new RuntimeException("Octane did not listen on port {$this->port} within 45 s.\n".$this->diagnostics());
    }

    public function stop(): void
    {
        if ($this->process?->isRunning()) {
            // SIGTERM : Octane arrête FrankenPHP puis se termine.
            $this->process->stop(15, SIGTERM);
        }

        $this->process = null;
        $this->watchdog?->stop(1, SIGKILL);
        $this->watchdog = null;

        if (is_dir($this->directory)) {
            self::removeDirectory($this->directory);
        }
    }

    /**
     * Motif de `pkill -f` du `frankenphp` de ce serveur. `[f]rankenphp` ne se reconnaît pas lui-même : la ligne de
     * commande du `sh` du watchdog contient ce texte et le dossier, et sous Linux `pkill` n'exclut pas ses ancêtres
     * (macOS si) ; avec `frankenphp.*dossier`, le watchdog se tuerait avant le `rm -rf`.
     */
    public static function killPattern(string $directory): string
    {
        return '[f]rankenphp.*'.$directory;
    }

    /**
     * Garde : si le processus de test disparaît sans passer par `stop()` (SIGTERM, `kill -9`), le serveur ne doit pas
     * rester actif avec son port et son dossier. Un petit `sh` indépendant surveille le test, puis arrête Octane
     * (SIGTERM), tue le `frankenphp` qui porte encore le dossier de test dans sa ligne de commande, et le supprime.
     * En fonctionnement normal, `stop()` le tue avant qu'il n'agisse.
     */
    private function startWatchdog(): void
    {
        $script = 'while kill -0 "$1" 2>/dev/null; do sleep 1; done; kill -TERM "$2" 2>/dev/null; sleep 2; '
            .'pkill -KILL -f "$3" 2>/dev/null; rm -rf "$4"';

        $this->watchdog = new Process(['sh', '-c', $script, 'octane-watchdog', (string) getmypid(), (string) $this->process?->getPid(), self::killPattern($this->directory), $this->directory]);
        $this->watchdog->setTimeout(null);
        $this->watchdog->start();
    }

    /** Sortie du serveur et dernières lignes du journal Laravel, pour comprendre un échec. */
    public function diagnostics(): string
    {
        $log = @file_get_contents($this->directory.'/storage/logs/laravel.log');

        return 'server output: '.trim(($this->process?->getOutput() ?? '').($this->process?->getErrorOutput() ?? ''))
            ."\nlaravel.log: ".($log === false ? '(none)' : substr($log, -2000));
    }

    /**
     * @return array<string, string>
     */
    private function environment(): array
    {
        return [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_HOST' => config()->string('hosts.app'),
            'ADMIN_HOST' => (string) config('hosts.admin'),
            'GUEST_DOMAIN' => config()->string('hosts.guest_domain'),
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->databasePath(),
            'DB_URL' => '',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'LOG_CHANNEL' => 'single',
            'LARAVEL_STORAGE_PATH' => $this->directory.'/storage',
            'OCTANE_SERVER' => 'frankenphp',
            'XDG_CONFIG_HOME' => $this->directory.'/xdg',
            'XDG_DATA_HOME' => $this->directory.'/xdg',
            'PATH' => dirname($this->binary).PATH_SEPARATOR.(string) getenv('PATH'),
            ...$this->extraEnvironment,
        ];
    }

    private function writeWorkerFiles(): void
    {
        $original = base_path('vendor/laravel/octane/bin/frankenphp-worker.php');
        $source = (string) file_get_contents($original);

        $patched = str_replace(
            ["require __DIR__.'/bootstrap.php'", 'new ApplicationFactory($basePath)'],
            ["require '".dirname($original)."/bootstrap.php'", 'new \\'.TestApplicationFactory::class.'($basePath)'],
            $source,
            $replaced,
        );

        if ($replaced !== 2) {
            $missing = array_values(array_filter(
                ["require __DIR__.'/bootstrap.php'", 'new ApplicationFactory($basePath)'],
                static fn (string $needle): bool => ! str_contains($source, $needle),
            ));

            throw new RuntimeException(sprintf(
                '%s changed (Octane %s): %d of 2 expected strings replaced, missing: %s. Update OctaneServer::writeWorkerFiles().',
                $original,
                InstalledVersions::getPrettyVersion('laravel/octane'),
                $replaced,
                implode(' and ', $missing) ?: '(none found missing: a string occurs twice)',
            ));
        }

        file_put_contents($this->directory.'/frankenphp-worker.php', $patched);

        // Limite de corps : le fichier réel de la prod (tâche 69), importé tel quel.
        $limit = base_path('docker/caddy/request-body-limit.caddy');

        // Dérivé du stub d'Octane : HTTP seul, sans journal d'accès ; un site `:{port}` accepte n'importe quel Host.
        file_put_contents($this->directory.'/Caddyfile', <<<CADDY
        {
        	{\$CADDY_GLOBAL_OPTIONS}
        	admin {\$CADDY_SERVER_ADMIN_HOST}:{\$CADDY_SERVER_ADMIN_PORT}
        	frankenphp {
        		worker {
        			file "{$this->directory}/frankenphp-worker.php"
        			{\$CADDY_SERVER_WORKER_DIRECTIVE}
        		}
        	}
        }

        {\$CADDY_SERVER_SERVER_NAME} {
        	route {
        		root * "{$this->directory}"
        		import {$limit}
        		php_server {
        			index frankenphp-worker.php
        			try_files {path} frankenphp-worker.php
        		}
        	}
        }

        CADDY);
    }

    /**
     * `octane:start` exige `public/frankenphp-worker.php` (ignoré par git) et le copie du stub d'Octane s'il manque,
     * sans `declare(strict_types=1)` : Pint (`composer lint:check`) échouerait ensuite sur ce fichier généré. On le crée
     * donc déjà conforme ; le serveur de test n'utilise pas ce fichier (son worker est celui de `writeWorkerFiles`).
     */
    private static function ensurePublicWorkerScript(): void
    {
        $target = public_path('frankenphp-worker.php');

        if (is_file($target)) {
            return;
        }

        $stub = (string) file_get_contents(base_path('vendor/laravel/octane/src/Commands/stubs/frankenphp-worker.php'));

        file_put_contents($target, preg_replace('/\A<\?php\n+/', "<?php\n\ndeclare(strict_types=1);\n\n", $stub, 1));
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
