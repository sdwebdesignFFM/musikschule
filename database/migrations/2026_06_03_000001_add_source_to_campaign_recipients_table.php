<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_recipients', function (Blueprint $table) {
            // Quelle des Empfängers: 'list' = über eine Liste eingefroren,
            // 'manual' = einzeln von Hand hinzugefügt, NULL = unbekannt
            // (Altbestand vor Einführung dieses Feldes).
            $table->string('source', 16)->nullable()->after('student_id');
        });

        // Backfill: Nur dort als 'list' kennzeichnen, wo es sich über den
        // Audit-Pivot (campaign_student_list) BEWEISEN lässt. Fehlt der
        // Audit-Eintrag, bleibt die Quelle NULL/„Unbekannt" — wir behaupten
        // bewusst nicht 'manual', da Altbestand nicht rekonstruierbar ist.
        DB::table('campaign_recipients')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                $fromList = DB::table('campaign_student_list as csl')
                    ->join('student_list_members as slm', 'slm.student_list_id', '=', 'csl.student_list_id')
                    ->where('csl.campaign_id', $row->campaign_id)
                    ->where('slm.student_id', $row->student_id)
                    ->exists();

                if ($fromList) {
                    DB::table('campaign_recipients')
                        ->where('id', $row->id)
                        ->update(['source' => 'list']);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('campaign_recipients', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
