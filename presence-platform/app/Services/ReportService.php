<?php

namespace App\Services;

use Illuminate\Support\Collection;

class ReportService
{
    public function attendancePdf(Collection $attendances, string $className, string $from, string $to): string
    {
        $lines = [
            'Rapport de presence - '.$className,
            'Periode : '.$from.' au '.$to,
            '',
            'DATE       MATRICULE   ELEVE                         COURS                    STATUT',
            str_repeat('-', 92),
        ];

        foreach ($attendances as $attendance) {
            $student = $attendance->student;
            $schedule = $attendance->attendanceSession->schedule;
            $date = $attendance->attendanceSession->session_date->format('d/m/Y');
            $name = $student->last_name.' '.$student->first_name;
            $lines[] = sprintf('%-10s %-11s %-29s %-24s %s', $date, $student->student_number, $name, $schedule->course->name, strtoupper($attendance->status));
        }

        if ($attendances->isEmpty()) {
            $lines[] = 'Aucune presence enregistree pour cette periode.';
        }

        return $this->makePdf($lines);
    }

    private function makePdf(array $lines): string
    {
        $pages = array_chunk($lines, 48);
        $fontId = 3 + (count($pages) * 2);
        $objects = [];
        $pageIds = [];

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        foreach ($pages as $index => $pageLines) {
            $pageId = 3 + ($index * 2);
            $contentId = $pageId + 1;
            $pageIds[] = $pageId.' 0 R';
            $content = "BT\n/F1 12 Tf\n50 800 Td\n";
            foreach ($pageLines as $lineIndex => $line) {
                if ($lineIndex === 1) {
                    $content .= "/F1 9 Tf\n0 -24 Td\n";
                } elseif ($lineIndex > 1) {
                    $content .= "0 -15 Td\n";
                }
                $content .= '('.$this->escapePdfText($line).") Tj\n";
            }
            $content .= "ET\n";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 '.$fontId.' 0 R >> >> /Contents '.$contentId.' 0 R >>';
            $objects[$contentId] = '<< /Length '.strlen($content).">>\nstream\n".$content."endstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pageIds).'] /Count '.count($pageIds).' >>';
        $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$object."\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($id = 1; $id <= count($objects); $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xrefOffset."\n%%EOF";

        return $pdf;
    }

    private function escapePdfText(string $text): string
    {
        $ascii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : $text;
        $ascii = $ascii === false ? '' : $ascii;
        $ascii = substr($ascii, 0, 110);
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $ascii);
    }
}
