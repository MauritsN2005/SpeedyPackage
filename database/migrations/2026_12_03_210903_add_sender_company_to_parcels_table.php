<?php

/*
 * Bij een zending kan ook de bedrijfsnaam van de afzender worden opgeslagen.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ik voeg het veld alleen toe als het nog ontbreekt. Bij oudere pakketten mag het leeg zijn.
     */
    public function up(): void
    {
        Schema::whenTableDoesntHaveColumn('parcels', 'sender_company', function (Blueprint $table): void {
            $table->string('sender_company', 120)->nullable();
        });
    }

    /**
     * Bij terugdraaien verwijder ik het veld voor de bedrijfsnaam.
     */
    public function down(): void
    {
        Schema::table('parcels', function (Blueprint $table): void {
            $table->dropColumn('sender_company');
        });
    }
};
