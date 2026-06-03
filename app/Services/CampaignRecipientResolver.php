<?php

namespace App\Services;

use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CampaignRecipientResolver
{
    /**
     * Loest die Student-IDs auf, die als CampaignRecipient angelegt werden sollen.
     * Soft-deleted Schueler werden in allen Modi gefiltert, damit Counter
     * (z.B. "X Empfaenger hinzugefuegt") nicht luegen und keine Geister-Pending
     * in den Statistiken auftauchen.
     *
     * 'sources' bildet jede Student-ID auf ihre Herkunft ab ('list' oder
     * 'manual'). Listen-Mitglieder gewinnen gegenüber Einzel-Extras, falls ein
     * Schüler über beide Wege erfasst wird.
     *
     * @return array{ids: Collection<int, int>, listIds: array<int>, sources: array<int, string>}
     */
    public function resolve(string $mode, array $data): array
    {
        $studentIds = collect();
        $listIds = [];
        $sources = [];

        switch ($mode) {
            case 'alle_aktiven':
                $studentIds = Student::where('active', true)->pluck('id');
                foreach ($studentIds as $id) {
                    $sources[$id] = 'list';
                }
                break;

            case 'aus_listen':
                $listIds = array_values(array_filter((array) ($data['studentListIds'] ?? [])));

                if (! empty($listIds)) {
                    $listMemberIds = DB::table('student_list_members')
                        ->join('students', 'students.id', '=', 'student_list_members.student_id')
                        ->whereIn('student_list_id', $listIds)
                        ->whereNull('students.deleted_at')
                        ->pluck('student_list_members.student_id');

                    $studentIds = $studentIds->merge($listMemberIds);
                    foreach ($listMemberIds as $id) {
                        $sources[$id] = 'list';
                    }
                }

                $extraIds = array_values(array_filter((array) ($data['extraStudentIds'] ?? [])));
                if (! empty($extraIds)) {
                    $extraStudentIds = Student::whereIn('id', $extraIds)->pluck('id');
                    $studentIds = $studentIds->merge($extraStudentIds);
                    foreach ($extraStudentIds as $id) {
                        // Listen-Mitgliedschaft hat Vorrang: nur als 'manual'
                        // markieren, wenn nicht bereits über eine Liste erfasst.
                        $sources[$id] ??= 'manual';
                    }
                }
                break;

            case 'manuell':
                $manualIds = array_values(array_filter((array) ($data['studentIds'] ?? [])));
                if (! empty($manualIds)) {
                    $studentIds = Student::whereIn('id', $manualIds)->pluck('id');
                    foreach ($studentIds as $id) {
                        $sources[$id] = 'manual';
                    }
                }
                break;
        }

        return [
            'ids' => $studentIds->unique()->values(),
            'listIds' => $listIds,
            'sources' => $sources,
        ];
    }
}
