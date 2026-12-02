<?php

namespace App\Console\Commands;

use App\Services\Verkeer\NdwTraffic;
use Illuminate\Console\Command;
use Throwable;

class ImportTraffic extends Command
{
    protected $signature = 'speedypackage:verkeer';

    protected $description = 'Ververs NDW-verkeersmeldingen per provincie';

    public function handle(NdwTraffic $traffic): int
    {
        try {
            $updated = $traffic->refresh();
        } catch (Throwable $error) {
            $this->error('Verkeer kon niet worden ververst. De vorige meldingen blijven beschikbaar.');

            return self::FAILURE;
        }

        $this->info("$updated verkeersmeldingen verwerkt.");

        return self::SUCCESS;
    }
}
