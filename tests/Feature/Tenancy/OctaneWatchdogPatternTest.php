<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\Support\Octane\OctaneServer;

/*
 * Le motif du watchdog doit trouver le `frankenphp` du serveur de test et **pas** le `sh` du watchdog, dont la ligne
 * de commande contient le motif lui-même (Linux : `pkill` n'exclut pas ses ancêtres).
 */

it('matches the test frankenphp and not the watchdog shell whose command line carries the pattern', function (): void {
    if ((new ExecutableFinder)->find('pgrep') === null) {
        $this->markTestSkipped('pgrep is not available');
    }

    $directory = sys_get_temp_dir().'/octane-test-pattern'.bin2hex(random_bytes(4));
    $pattern = OctaneServer::killPattern($directory);

    // Un faux serveur : une ligne de commande `frankenphp … <dossier>` ; un faux watchdog : le motif dans la sienne.
    $server = new Process(['sh', '-c', 'sleep 20; true', 'frankenphp', 'run', '-c', $directory.'/Caddyfile']);
    $watchdog = new Process(['sh', '-c', 'sleep 20; true', 'octane-watchdog', $pattern, $directory]);
    $server->start();
    $watchdog->start();
    usleep(300_000);
    [$serverPid, $watchdogPid] = [$server->getPid(), $watchdog->getPid()];

    $found = new Process(['pgrep', '-f', $pattern]);
    $found->run();
    $pids = array_map('intval', array_filter(explode("\n", trim($found->getOutput()))));

    $server->stop(0, SIGKILL);
    $watchdog->stop(0, SIGKILL);

    expect($pids)->toContain($serverPid)
        ->and($pids)->not->toContain($watchdogPid);
});
