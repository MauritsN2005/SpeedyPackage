<?php

/*
 * Meer informatie over bezorging en locatie hoort in eigen kolommen.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ik voeg velden toe voor een brievenbuspakket, handtekening, afleverlocatie en de wegpunten van
     * NDW.
     */
    public function up(): void
    {
        Schema::whenTableDoesntHaveColumn('parcel_details', 'is_letterbox', function (Blueprint $table): void {
            $table->boolean('is_letterbox')->default(false);
        });
        Schema::whenTableDoesntHaveColumn('parcel_details', 'requires_signature', function (Blueprint $table): void {
            $table->boolean('requires_signature')->default(false);
        });

        Schema::whenTableDoesntHaveColumn('parcel_delivery_proofs', 'delivery_location', function (Blueprint $table): void {
            $table->string('delivery_location', 160)->nullable();
        });
        Schema::whenTableDoesntHaveColumn('parcel_delivery_proofs', 'signature', function (Blueprint $table): void {
            $table->text('signature')->nullable();
        });

        Schema::whenTableDoesntHaveColumn('traffic_notices', 'location_paths', function (Blueprint $table): void {
            $table->json('location_paths')->nullable();
        });
    }

    /**
     * Bij terugdraaien gaan deze extra bezorg- en verkeersvelden uit de tabellen.
     */
    public function down(): void
    {
        Schema::table('traffic_notices', function (Blueprint $table): void {
            $table->dropColumn('location_paths');
        });

        Schema::table('parcel_delivery_proofs', function (Blueprint $table): void {
            $table->dropColumn(['delivery_location', 'signature']);
        });

        Schema::table('parcel_details', function (Blueprint $table): void {
            $table->dropColumn(['is_letterbox', 'requires_signature']);
        });
    }
};
