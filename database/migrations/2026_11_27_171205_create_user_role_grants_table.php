<?php

/*
 * Met deze migratie kan één account extra rollen krijgen zonder dat de hoofdrol verandert.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ik voeg de tabel voor extra rollen toe. In MySQL vervang ik ook de controle die bepaalt wie een
     * pakketstap mag opslaan.
     */
    public function up(): void
    {
        $usesMySqlTriggers = DB::getDriverName() !== 'sqlite';
        if (! Schema::hasTable('user_role_grants')) {
            Schema::create('user_role_grants', function (Blueprint $table) use ($usesMySqlTriggers): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->enum('role', ['customer', 'depot', 'courier', 'admin']);
                $region = $table->string('region_code', 2)->nullable();
                if ($usesMySqlTriggers) {
                    $region->charset('ascii')->collation('ascii_bin');
                }
                $table->foreign('region_code')->references('code')->on('regions');
                $table->unique(['user_id', 'role']);
            });
        }

        if ($usesMySqlTriggers) {
            $this->installParcelTrigger('parcel_events_validate_roles', true);
            DB::unprepared('DROP TRIGGER IF EXISTS parcel_events_validate');
        }
    }

    /**
     * Ik zet voor MySQL de oude controle terug voordat ik de tabel voor extra rollen opruim.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->installParcelTrigger('parcel_events_validate', false);
            DB::unprepared('DROP TRIGGER IF EXISTS parcel_events_validate_roles');
        }

        Schema::dropIfExists('user_role_grants');
    }

    /**
     * De trigger controleert ook in de database de volgorde van de stappen, het sorteervak en de
     * koerier.
     */
    private function installParcelTrigger(string $name, bool $includeGrants): void
    {
        if (DB::table('information_schema.TRIGGERS')->whereRaw('TRIGGER_SCHEMA = DATABASE()')->where('TRIGGER_NAME', $name)->exists()) {
            return;
        }

        $depot = "u.role IN ('depot', 'admin')";
        $courier = "u.role = 'courier'";
        $courierInRegion = "$courier AND u.region_code = p.region_code";
        if ($includeGrants) {
            $depot = "($depot OR EXISTS (SELECT 1 FROM user_role_grants g WHERE g.user_id = u.id AND g.role = 'depot'))";
            $courierInRegion = "(($courierInRegion) OR EXISTS (
                SELECT 1 FROM user_role_grants g WHERE g.user_id = u.id AND g.role = 'courier' AND g.region_code = p.region_code
            ))";
            $courier = "($courier OR EXISTS (SELECT 1 FROM user_role_grants g WHERE g.user_id = u.id AND g.role = 'courier'))";
        }

        DB::unprepared(<<<SQL
            CREATE TRIGGER $name
            BEFORE INSERT ON parcel_events FOR EACH ROW
            BEGIN
                DECLARE lastStage TINYINT UNSIGNED;
                DECLARE lastEventTime DATETIME;

                SELECT COALESCE(MAX(e.stage), 0), MAX(e.created_at)
                  INTO lastStage, lastEventTime
                FROM parcel_events AS e
                WHERE e.parcel_id = NEW.parcel_id;

                IF NEW.stage <> lastStage + 1 OR NEW.created_at < lastEventTime THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'De pakketstatus of het tijdstip sluit niet aan op de tijdlijn.';
                END IF;

                IF NEW.stage IN (2, 3, 4) AND NOT EXISTS (
                    SELECT 1 FROM users AS u
                    WHERE u.id = NEW.actor_id AND u.is_active = 1 AND $depot
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Deze handeling is voor een actieve distributiemedewerker.';
                END IF;

                IF NEW.stage = 3 AND NOT EXISTS (
                    SELECT 1 FROM parcels AS p JOIN regions AS r ON r.code = p.region_code
                    WHERE p.id = NEW.parcel_id AND CAST(r.sorting_bin AS BINARY) = CAST(NEW.location_label AS BINARY)
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Dit sorteervak hoort bij een ander rayon.';
                END IF;

                IF NEW.stage = 4 AND NOT EXISTS (
                    SELECT 1 FROM parcels AS p JOIN users AS u ON u.id = NEW.courier_id
                    WHERE p.id = NEW.parcel_id AND u.is_active = 1 AND $courierInRegion
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kies een actieve koerier uit het rayon van dit pakket.';
                END IF;

                IF NEW.stage = 5 AND NOT EXISTS (
                    SELECT 1 FROM parcel_events AS e JOIN users AS u ON u.id = e.courier_id
                    WHERE e.parcel_id = NEW.parcel_id AND e.stage = 4 AND u.id = NEW.actor_id
                      AND u.is_active = 1 AND $courier
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Alleen de toegewezen koerier kan de aflevering vastleggen.';
                END IF;
            END
            SQL);
    }
};
