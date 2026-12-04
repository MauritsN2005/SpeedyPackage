<?php

/*
 * Deze migratie bouwt het SpeedyPackage-schema voor de SQLite-tests. MySQL gebruikt het SQL-bestand.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ik maak de projecttabellen en controleer via SQLite-triggers enkele regels die ook in het
     * MySQL-schema staan.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            throw new RuntimeException('Gebruik voor MySQL of MariaDB het SpeedyPackage-schema in database/sql/01_schema.sql.');
        }

        Schema::create('regions', function (Blueprint $table): void {
            $table->string('code', 2)->primary();
            $table->string('name')->unique();
            $table->string('sorting_bin', 40)->unique();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 16)->default('customer');
            $table->string('region_code', 2)->nullable();
            $table->foreign('region_code')->references('code')->on('regions');
            $table->boolean('is_active')->default(true);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });

        Schema::create('parcels', function (Blueprint $table): void {
            $table->id();
            $table->string('tracking_code', 16)->unique();
            $table->foreignId('sender_user_id')->constrained('users');
            foreach (['sender', 'recipient'] as $party) {
                $table->string($party.'_name');
                $table->string($party.'_street');
                $table->string($party.'_house_number', 20);
                $table->string($party.'_postcode', 6);
                $table->string($party.'_city');
            }
            $table->string('recipient_email', 254)->index();
            $table->string('region_code', 2);
            $table->foreign('region_code')->references('code')->on('regions');
            $table->timestamp('created_at');
        });

        Schema::create('parcel_recipients', function (Blueprint $table): void {
            $table->foreignId('parcel_id')->primary()->constrained();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('linked_at');
        });

        Schema::create('parcel_statuses', function (Blueprint $table): void {
            $table->unsignedTinyInteger('stage')->primary();
            $table->string('code', 40)->unique();
            $table->string('label', 120);
        });

        Schema::create('parcel_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parcel_id')->constrained();
            $table->unsignedTinyInteger('stage');
            $table->foreign('stage')->references('stage')->on('parcel_statuses');
            $table->foreignId('actor_id')->constrained('users');
            $table->string('method', 20);
            $table->string('location_label');
            $table->foreignId('courier_id')->nullable()->constrained('users');
            $table->timestamp('created_at');
            $table->unique(['parcel_id', 'stage']);
            $table->index(['courier_id', 'parcel_id']);
            $table->index(['stage', 'parcel_id']);
        });

        Schema::create('billing_clients', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('billing_exports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('billing_client_id')->constrained();
            $table->string('request_key', 128);
            $table->timestamp('created_at');
            $table->unique(['billing_client_id', 'request_key']);
        });

        Schema::create('billing_export_items', function (Blueprint $table): void {
            $table->foreignId('parcel_id')->primary();
            $table->foreignId('export_id')->constrained('billing_exports');
            $table->unsignedTinyInteger('delivered_stage')->default(5);
            $table->foreign(['parcel_id', 'delivered_stage'])->references(['parcel_id', 'stage'])->on('parcel_events');
        });

        Schema::create('traffic_sources', function (Blueprint $table): void {
            $table->string('code', 64)->primary();
            $table->string('name');
            $table->text('feed_url')->nullable();
            $table->timestamp('last_success_at')->nullable();
        });

        Schema::create('traffic_notices', function (Blueprint $table): void {
            $table->id();
            $table->string('source_code', 64);
            $table->foreign('source_code')->references('code')->on('traffic_sources');
            $table->string('external_id');
            $table->string('kind', 24);
            $table->text('road')->nullable();
            $table->text('location_label');
            $table->text('description');
            $table->unsignedInteger('delay_minutes')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('source_updated_at');
            $table->timestamp('last_seen_at');
            $table->boolean('is_active')->default(true);
            $table->unique(['source_code', 'external_id']);
        });

        Schema::create('traffic_notice_regions', function (Blueprint $table): void {
            $table->foreignId('notice_id')->constrained('traffic_notices')->cascadeOnDelete();
            $table->string('region_code', 2);
            $table->foreign('region_code')->references('code')->on('regions');
            $table->primary(['notice_id', 'region_code']);
        });

        foreach (config('speedypackage.regions') as $code => $name) {
            DB::table('regions')->insert(['code' => $code, 'name' => $name, 'sorting_bin' => $code.'-01']);
        }
        DB::table('parcel_statuses')->insert([
            ['stage' => 1, 'code' => 'aangemeld', 'label' => 'Aangemeld'],
            ['stage' => 2, 'code' => 'binnengekomen', 'label' => 'Binnengekomen in distributiecentrum'],
            ['stage' => 3, 'code' => 'gesorteerd', 'label' => 'Gesorteerd'],
            ['stage' => 4, 'code' => 'onderweg', 'label' => 'Onderweg met koerier'],
            ['stage' => 5, 'code' => 'afgeleverd', 'label' => 'Afgeleverd'],
        ]);
        DB::table('traffic_sources')->insert([
            'code' => 'ndw_actueel',
            'name' => 'NDW Actueel beeld',
            'feed_url' => 'https://opendata.ndw.nu/actueel_beeld.xml.gz',
        ]);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER parcels_register AFTER INSERT ON parcels
            BEGIN
                INSERT INTO parcel_events (parcel_id, stage, actor_id, method, location_label, created_at)
                VALUES (NEW.id, 1, NEW.sender_user_id, 'web', NEW.sender_city, NEW.created_at);
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER parcel_events_validate BEFORE INSERT ON parcel_events
            BEGIN
                SELECT RAISE(ABORT, 'Ongeldige pakketovergang')
                WHERE NEW.stage <> (SELECT COALESCE(MAX(stage), 0) + 1 FROM parcel_events WHERE parcel_id = NEW.parcel_id)
                    OR NEW.created_at < (SELECT MAX(created_at) FROM parcel_events WHERE parcel_id = NEW.parcel_id)
                    OR (NEW.stage = 4) <> (NEW.courier_id IS NOT NULL)
                    OR (NEW.stage = 5 AND NEW.method NOT IN ('qr', 'handmatig'));
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE VIEW parcel_overview AS
            SELECT p.id AS parcel_id, p.tracking_code, p.sender_user_id, r.user_id AS recipient_user_id,
                p.region_code, d.courier_id, s.stage, s.code AS delivery_status, s.label AS status_label,
                e.location_label AS last_location, e.created_at AS status_changed_at, b.export_id,
                CASE WHEN b.export_id IS NOT NULL THEN 'geexporteerd'
                     WHEN s.stage = 5 THEN 'klaar_voor_facturatie' ELSE 'niet_bezorgd' END AS billing_status
            FROM parcels p
            JOIN parcel_events e ON e.parcel_id = p.id AND e.stage = (
                SELECT MAX(h.stage) FROM parcel_events h WHERE h.parcel_id = p.id
            )
            JOIN parcel_statuses s ON s.stage = e.stage
            LEFT JOIN parcel_recipients r ON r.parcel_id = p.id
            LEFT JOIN parcel_events d ON d.parcel_id = p.id AND d.stage = 4
            LEFT JOIN billing_export_items b ON b.parcel_id = p.id
            SQL);
    }

    /**
     * Ik ruim de projecttabellen en extra velden op als deze migratie wordt teruggedraaid.
     */
    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS parcel_overview');
        foreach ([
            'traffic_notice_regions', 'traffic_notices', 'traffic_sources',
            'billing_export_items', 'billing_exports', 'personal_access_tokens', 'billing_clients',
            'parcel_events', 'parcel_statuses', 'parcel_recipients', 'parcels',
        ] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['region_code']);
            $table->dropColumn(['role', 'region_code', 'is_active', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
        });
        Schema::dropIfExists('regions');
    }
};
