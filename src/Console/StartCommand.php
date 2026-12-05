<?php

declare(strict_types=1);

namespace Tau\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Console\Output\OutputInterface;

final class StartCommand extends Command
{
    protected $signature = 'tau:start
        {--entry= : Server entry file for the SSR renderer}
        {--host= : Address for the SSR renderer}
        {--port= : Port for the SSR renderer}';

    protected $description = 'Start the Tau SSR server';

    public function handle(): int
    {
        $command = ['npm', 'run', 'start', '--'];

        foreach (['entry', 'host', 'port'] as $name) {
            $value = $this->option($name);

            if ($value !== null) {
                $command[] = "--{$name}={$value}";
            }
        }

        $process = Process::path(base_path())
            ->forever()
            ->start($command, function (string $type, string $buffer): void {
                $output = $type === 'err'
                    ? $this->output->getErrorStyle()
                    : $this->output;

                $output->write($buffer, false, OutputInterface::OUTPUT_RAW);
            });

        $this->trap(fn () => [SIGINT, SIGTERM], fn () => $process->stop());

        try {
            return $process->wait()->exitCode() ?? self::FAILURE;
        } finally {
            $this->untrap();
            $process->stop();
        }
    }
}
