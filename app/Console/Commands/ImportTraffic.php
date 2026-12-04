<?php

/*
 * Met dit Artisan-commando kan ik NDW verversen vanuit de terminal of de scheduler.
 */

namespace App\Console\Commands;

use App\Services\Verkeer\NdwRefresh;
use App\Services\Verkeer\NdwTraffic;
use Illuminate\Console\Command;
use Throwable;

class ImportTraffic extends Command
{
    protected $signature = 'speedypackage:verkeer {--planning : Ververs de geplande NDW-afsluitingen}';

    protected $description = 'Ververs NDW-verkeersmeldingen per provincie';

    /**
     * Ik kies tussen actueel en planning. Bij een fout krijgt de terminal een melding en blijven de
     * vorige gegevens bruikbaar.
     */
    public function handle(NdwTraffic $traffic, NdwRefresh $refresh): int
    {
        $planning = (bool) $this->option('planning');
        if ($planning) {
            $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
            if ($memoryLimit > 0 && $memoryLimit < 256 * 1024 * 1024) {
                ini_set('memory_limit', '256M');
            }
        }

        try {
            $updated = $refresh->run($traffic, $planning);
        } catch (Throwable $error) {
            report($error);
            $this->error('Verkeer kon niet worden ververst. De vorige meldingen blijven beschikbaar.');

            return self::FAILURE;
        }

        if ($updated === null) {
            $this->info('De NDW-verversing is al bezig.');

            return self::SUCCESS;
        }

        $this->info("$updated verkeersmeldingen verwerkt.");

        return self::SUCCESS;
    }
}
