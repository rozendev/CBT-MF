<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\StateRegistry;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class StatesCheck extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'states:check';
    protected $description = 'Inspect and verify declarative CBT state machine definitions.';
    protected $options     = [
        '--json' => 'Output full declarative state registry and consistency check as JSON',
    ];

    public function run(array $params)
    {
        $asJson  = array_key_exists('json', $params) || CLI::getOption('json') !== null;
        $payload = StateRegistry::toArray();

        if ($asJson) {
            CLI::write((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return $payload['consistency']['ok'] ? EXIT_SUCCESS : EXIT_ERROR;
        }

        $machines = $payload['machines'];
        CLI::write(sprintf('State Registry: %d state machines', count($machines)), 'green');
        foreach ($machines as $name => $machine) {
            CLI::write(sprintf(
                '  - %-24s states=%d transitions=%d',
                $name,
                count($machine['states']),
                count($machine['transitions'])
            ));
        }

        if (!$payload['consistency']['ok']) {
            foreach ($payload['consistency']['errors'] as $error) {
                CLI::error('Consistency error: ' . $error);
            }
            return EXIT_ERROR;
        }

        CLI::write('Consistency check: OK', 'green');
        return EXIT_SUCCESS;
    }
}
