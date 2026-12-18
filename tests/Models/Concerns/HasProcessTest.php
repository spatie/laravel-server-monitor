<?php

use Spatie\ServerMonitor\CheckDefinitions\Diskspace;
use Spatie\ServerMonitor\Models\Check;
use Spatie\ServerMonitor\Models\Host;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->createHost('my-host', null, ['diskspace']);

    $this->check = Check::first();
});

it('uses the host in the process command', function () {
    expect($this->check->getProcessCommand())->toBe(
        "ssh my-host 'bash -se <<EOF-LARAVEL-SERVER-MONITOR".PHP_EOL
        .'set -e'.PHP_EOL
        .'df -P .'.PHP_EOL
        ."EOF-LARAVEL-SERVER-MONITOR'"
    );
});

it('uses its host custom port in the process command', function () {
    tap($this->check->host, function (Host $host) {
        $host->port = 123;
        $host->save();
    });

    $this->check->getProcessCommand();

    expect($this->check->getProcessCommand())->toStartWith("ssh my-host -p 123 'bash");
});

it('uses its host custom ssh user in the process command', function () {
    tap($this->check->host, function (Host $host) {
        $host->ssh_user = 'my-ssh-user';
        $host->save();
    });

    $this->check->getProcessCommand();

    expect($this->check->getProcessCommand())->toStartWith("ssh my-ssh-user@my-host 'bash");
});

it('will use the ip address instead of the host name', function () {
    tap($this->check->host, function (Host $host) {
        $host->ip = '1.2.3.4';
        $host->save();
    });

    $this->check->getProcessCommand();

    expect($this->check->getProcessCommand())->toStartWith("ssh 1.2.3.4 'bash");
});

it('will use the prefix specified in the config file', function () {
    $prefix = '-q';

    $this->app['config']->set('server-monitor.ssh_command_prefix', $prefix);

    tap($this->check->host, function (Host $host) {
        $host->ip = '1.2.3.4';
        $host->save();
    });

    $this->check->getProcessCommand();

    expect($this->check->getProcessCommand())->toStartWith("ssh {$prefix} 1.2.3.4 'bash");
});

it('will use the suffix specified in the config file', function () {
    $suffix = '-o UserKnownHostsFile=/dev/null -o StrictHostKeyChecking=no';

    $this->app['config']->set('server-monitor.ssh_command_suffix', $suffix);

    tap($this->check->host, function (Host $host) {
        $host->ip = '1.2.3.4';
        $host->save();
    });

    $this->check->getProcessCommand();

    expect($this->check->getProcessCommand())->toStartWith("ssh 1.2.3.4 {$suffix} 'bash");
});

it('passes the check command to ssh as one unchanged script argument', function (string $command) {
    $definition = new Diskspace();
    $definition->command = $command;
    $this->app->instance(Diskspace::class, $definition);

    $locale = setlocale(LC_CTYPE, 0);
    setlocale(LC_CTYPE, 'C');

    try {
        $process = Process::fromShellCommandline(
            'ssh() { printf "%s\\n" "$#" "$1"; printf "%s" "$2"; }; '
            .$this->check->getProcessCommand()
        );
        $process->mustRun();

        expect($process->getOutput())->toBe(
            "2\nmy-host\nbash -se <<EOF-LARAVEL-SERVER-MONITOR".PHP_EOL
            .'set -e'.PHP_EOL
            .$command.PHP_EOL
            .'EOF-LARAVEL-SERVER-MONITOR'
        );
    } finally {
        setlocale(LC_CTYPE, $locale);
    }
})->with([
    'no quotes' => ['df -P .'],
    'single quotes' => ["grep -c 'Out of memory' /var/log/syslog"],
    'double quotes and expansions' => ['printf "%s" "$HOME `id` $(id)"'],
    'backslashes' => ['printf "%s\\n" C:\\\\logs\\\\app'],
    'multiple lines and operators' => ["printf first | cat && printf second;\nprintf third"],
    'quote breakout' => ["'; printf LOCAL_INJECTION; #"],
    'non-ASCII characters' => ["printf '%s' 'café 日本語 💥'"],
]);
