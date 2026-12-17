<?php

namespace Spatie\ServerMonitor\Models\Concerns;

use Spatie\ServerMonitor\Manipulators\Manipulator;
use Symfony\Component\Process\Process;

trait HasProcess
{
    public function getProcess(): Process
    {
        return blink()->once("process.{$this->id}", function () {
            $process = Process::fromShellCommandline($this->getProcessCommand());

            $process->setTimeout($this->getDefinition()->timeoutInSeconds());

            $manipulator = app(Manipulator::class);

            return $manipulator->manipulateProcess($process, $this);
        });
    }

    public function getProcessCommand(): string
    {
        $delimiter = 'EOF-LARAVEL-SERVER-MONITOR';

        $definition = $this->getDefinition();

        $portArgument = empty($this->host->port) ? '' : "-p {$this->host->port}";

        $sshCommandPrefix = config('server-monitor.ssh_command_prefix');
        $sshCommandSuffix = config('server-monitor.ssh_command_suffix');

        $result = 'ssh';
        if ($sshCommandPrefix) {
            $result .= ' '.$sshCommandPrefix;
        }
        $result .= ' '.$this->getTarget();
        if ($portArgument) {
            $result .= ' '.$portArgument;
        }
        if ($sshCommandSuffix) {
            $result .= ' '.$sshCommandSuffix;
        }
        $script = "bash -se <<$delimiter".PHP_EOL
            .'set -e'.PHP_EOL
            .$definition->command().PHP_EOL
            .$delimiter;

        // The script is passed as one single-quoted argument, so a single quote in a check's
        // command has to be written as '\'' to end the quoted string, add the quote and reopen it.
        $result .= " '".str_replace("'", "'\\''", $script)."'";

        return $result;
    }

    protected function getTarget(): string
    {
        $target = empty($this->host->ip)
            ? $this->host->name
            : $this->host->ip;

        if ($this->host->ssh_user) {
            $target = $this->host->ssh_user.'@'.$target;
        }

        return $target;
    }
}
