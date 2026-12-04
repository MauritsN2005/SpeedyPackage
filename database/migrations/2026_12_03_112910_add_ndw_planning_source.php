<?php

/*
 * De NDW-planning staat als aparte bron naast het actuele verkeer.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Ik registreer de planning met een eigen bronnaam en een eigen feedadres.
     */
    public function up(): void
    {
        DB::table('traffic_sources')->insertOrIgnore([
            'code' => 'ndw_planning',
            'name' => 'NDW-planning',
            'feed_url' => 'https://opendata.ndw.nu/planningsfeed_wegwerkzaamheden_en_evenementen.xml.gz',
        ]);
    }

    /**
     * Bij het terugdraaien verwijder ik ook de meldingen die bij deze bron horen.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('traffic_notices')->where('source_code', 'ndw_planning')->delete();
            DB::table('traffic_sources')->where('code', 'ndw_planning')->delete();
        });
    }
};
