<?php

/*
 * Ik wil per NDW-bron één verversing tegelijk, ook als iemand meerdere keren op de knop drukt.
 */

namespace App\Services\Verkeer;

use Carbon\CarbonImmutable;
use Illuminate\Console\Application;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Throwable;

use function Illuminate\Support\php_binary;

class NdwRefresh
{
    private const LockKey = 'speedypackage:ndw-import';

    private const StatusKey = 'speedypackage:ndw-import-status';

    private const CheckedKey = 'speedypackage:ndw-last-checked';

    private const OwnerVariable = 'SPEEDYPACKAGE_NDW_LOCK_OWNER';

    private const Lifetime = 600;

    /**
     * Ik geef het importslot door aan het achtergrondproces. De koerier kan ondertussen de routepagina
     * blijven gebruiken.
     */
    public function start(bool $planning = false): void
    {
        $lock = Cache::lock($this->cacheKey(self::LockKey, $planning), self::Lifetime);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->setStatus('running', $planning);
            $environment = [
                self::OwnerVariable => $lock->owner(),
            ];
            if (PHP_OS_FAMILY === 'Windows') {
                $cli = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'php.exe';
                $environment['SPEEDYPACKAGE_NDW_PHP'] = is_file($cli) ? $cli : php_binary();
                $ini = php_ini_loaded_file();
                if ($ini !== false) {
                    $environment['PHPRC'] = $ini;
                }
            }
            $process = Process::path(base_path())->timeout(10)->env($environment);

            if (PHP_OS_FAMILY === 'Windows') {
                $arguments = $planning
                    ? "@('artisan', 'speedypackage:verkeer', '--no-interaction', '--planning')"
                    : "@('artisan', 'speedypackage:verkeer', '--no-interaction')";
                $process->run([
                    'powershell.exe', '-NoProfile', '-NonInteractive', '-Command',
                    'Start-Process -FilePath $env:SPEEDYPACKAGE_NDW_PHP -ArgumentList '.$arguments.' -WorkingDirectory (Get-Location).Path -WindowStyle Hidden -ErrorAction Stop',
                ])->throw();
            } else {
                $command = 'speedypackage:verkeer --no-interaction'.($planning ? ' --planning' : '');
                $process->run(Application::formatCommandString($command).' > /dev/null 2>&1 &')->throw();
            }
        } catch (Throwable $error) {
            try {
                $this->setStatus('failed', $planning);
            } finally {
                $lock->release();
            }

            throw $error;
        }
    }

    /**
     * Ik controleer het slot, kies de bron en bewaar na succes het controletijdstip. Uiteindelijk geef
     * ik het slot vrij.
     */
    public function run(NdwTraffic $traffic, bool $planning = false): ?int
    {
        $owner = getenv(self::OwnerVariable);
        $lockKey = $this->cacheKey(self::LockKey, $planning);
        $lock = $owner === false ? Cache::lock($lockKey, self::Lifetime) : Cache::restoreLock($lockKey, $owner);
        $ownsLock = $owner === false ? $lock->get() : $lock->isOwnedByCurrentProcess();
        if (! $ownsLock) {
            return null;
        }

        try {
            $this->setStatus('running', $planning);
            $updated = $planning ? $traffic->refreshPlanning() : $traffic->refresh();
            Cache::put($this->cacheKey(self::CheckedKey, $planning), now()->getTimestamp(), now()->addDay());
            $this->setStatus('ready', $planning);

            return $updated;
        } catch (Throwable $error) {
            $this->setStatus('failed', $planning);

            throw $error;
        } finally {
            $lock->release();
        }
    }

    /**
     * De routepagina vraagt hiermee op of de import bezig, klaar of mislukt is.
     */
    public function status(bool $planning = false): ?string
    {
        return Cache::get($this->cacheKey(self::StatusKey, $planning));
    }

    /**
     * Ik haal het tijdstip van de laatste geslaagde broncontrole uit de cache.
     */
    public function lastCheckedAt(bool $planning = false): ?CarbonImmutable
    {
        $timestamp = Cache::get($this->cacheKey(self::CheckedKey, $planning));

        return is_int($timestamp) ? CarbonImmutable::createFromTimestampUTC($timestamp) : null;
    }

    /**
     * De status blijft kort in de cache zodat de routepagina die kan blijven opvragen.
     */
    private function setStatus(string $status, bool $planning): void
    {
        Cache::put($this->cacheKey(self::StatusKey, $planning), $status, self::Lifetime);
    }

    /**
     * Actueel en planning krijgen aparte cachesleutels en kunnen daardoor los van elkaar verversen.
     */
    private function cacheKey(string $key, bool $planning): string
    {
        return $planning ? $key.':planning' : $key;
    }
}
