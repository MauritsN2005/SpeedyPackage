<?php

/*
 * Deze migratie voegt de uitgebreidere pakketgegevens uit het PvE toe aan het basisschema.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ik voeg de tabellen voor tussenstappen, afwijkingen, bezorging en factuurbevestiging toe waar ze
     * nog ontbreken.
     */
    public function up(): void
    {
        $this->allowManualProof();

        if (! Schema::hasColumn('traffic_sources', 'last_publication_at')) {
            Schema::table('traffic_sources', function (Blueprint $table): void {
                $table->timestamp('last_publication_at')->nullable();
            });
        }

        if (! Schema::hasTable('parcel_details')) {
            Schema::create('parcel_details', function (Blueprint $table): void {
                $table->foreignId('parcel_id')->primary()->constrained();
                $table->foreignId('registered_by')->constrained('users');
                $table->unsignedInteger('weight_grams');
                $table->decimal('length_cm', 6, 1);
                $table->decimal('width_cm', 6, 1);
                $table->decimal('height_cm', 6, 1);
                $table->string('parcel_type', 24);
                $table->decimal('recipient_latitude', 10, 7);
                $table->decimal('recipient_longitude', 10, 7);
                $table->timestamp('notification_sent_at')->nullable();
            });
        }

        if (! Schema::hasTable('parcel_checkpoints')) {
            Schema::create('parcel_checkpoints', function (Blueprint $table): void {
                $table->foreignId('parcel_id')->constrained();
                $table->unsignedTinyInteger('step');
                $table->foreignId('actor_id')->constrained('users');
                $table->foreignId('courier_id')->nullable()->constrained('users');
                $table->string('method', 20);
                $table->string('location_label');
                $table->timestamp('created_at');
                $table->primary(['parcel_id', 'step']);
            });
        }

        if (! Schema::hasTable('parcel_incidents')) {
            Schema::create('parcel_incidents', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('parcel_id')->constrained();
                $table->foreignId('actor_id')->constrained('users');
                $table->string('kind', 30);
                $table->string('note', 500)->nullable();
                $table->timestamp('created_at');
                $table->foreignId('resolved_by')->nullable()->constrained('users');
                $table->string('resolution', 500)->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->index(['parcel_id', 'resolved_at']);
            });
        }

        if (! Schema::hasTable('parcel_delivery_proofs')) {
            Schema::create('parcel_delivery_proofs', function (Blueprint $table): void {
                $table->foreignId('parcel_id')->primary()->constrained();
                $table->string('outcome', 20);
                $table->string('neighbour_house_number', 20)->nullable();
            });
        }

        if (! Schema::hasTable('parcel_delivery_preferences')) {
            Schema::create('parcel_delivery_preferences', function (Blueprint $table): void {
                $table->foreignId('parcel_id')->primary()->constrained();
                $table->string('instructions', 500)->nullable();
                $table->string('phone', 24)->nullable();
                $table->timestamp('updated_at');
            });
        }

        if (! Schema::hasTable('billing_confirmations')) {
            Schema::create('billing_confirmations', function (Blueprint $table): void {
                $table->unsignedBigInteger('parcel_id')->primary();
                $table->foreign('parcel_id')->references('parcel_id')->on('billing_export_items');
                $table->string('invoice_reference', 120);
                $table->timestamp('confirmed_at');
            });
        }
    }

    /**
     * De controle in MySQL en MariaDB accepteert na de wijziging een QR-scan of een handmatig ingevulde
     * code als aflevermethode.
     */
    private function allowManualProof(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        $mariaDb = str_contains(strtolower(DB::selectOne('SELECT VERSION() AS db_version')->db_version), 'mariadb');
        if ($mariaDb) {
            $checks = DB::table('information_schema.CHECK_CONSTRAINTS')
                ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
                ->where('TABLE_NAME', 'parcel_events')
                ->get(['CONSTRAINT_NAME as name', 'CHECK_CLAUSE as clause']);
        } else {
            $checks = DB::table('information_schema.TABLE_CONSTRAINTS as tc')
                ->join('information_schema.CHECK_CONSTRAINTS as cc', function ($join): void {
                    $join->on('tc.CONSTRAINT_SCHEMA', '=', 'cc.CONSTRAINT_SCHEMA')
                        ->on('tc.CONSTRAINT_NAME', '=', 'cc.CONSTRAINT_NAME');
                })
                ->where('tc.CONSTRAINT_SCHEMA', DB::getDatabaseName())
                ->where('tc.TABLE_NAME', 'parcel_events')
                ->get(['tc.CONSTRAINT_NAME as name', 'cc.CHECK_CLAUSE as clause']);
        }

        $constraint = 'parcel_events_delivery_method_check';
        if ($checks->contains('name', $constraint)) {
            return;
        }

        $oldCheck = $checks->first(function (object $check): bool {
            $clause = preg_replace('/[\s\x60\x5c()]+/', '', strtolower($check->clause));

            return str_contains($clause, 'stage<>5') && preg_match("/method=(?:_[a-z0-9]+)?'qr'/", $clause) === 1;
        });

        if ($oldCheck === null) {
            throw new RuntimeException('De afleverbewijscontrole uit het geïmporteerde SpeedyPackage-schema ontbreekt.');
        }

        $drop = $mariaDb ? 'DROP CONSTRAINT' : 'DROP CHECK';
        $oldName = DB::getQueryGrammar()->wrap($oldCheck->name);
        DB::statement("ALTER TABLE parcel_events $drop $oldName, ADD CONSTRAINT $constraint CHECK (stage <> 5 OR method IN ('qr', 'handmatig'))");
    }

    /**
     * Voor het terugzetten is een back-up nodig. Zo gaat bestaande pakketgeschiedenis niet verloren door
     * een gewone rollback.
     */
    public function down(): void
    {
        throw new RuntimeException('Maak een databaseback-up en herstel deze migratie via die back-up om pakketgeschiedenis te behouden.');
    }
};
