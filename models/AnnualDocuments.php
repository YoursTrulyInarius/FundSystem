<?php
class AnnualDocuments {
    public static function attachments($year) {
        $photoMimeTypes = [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp']
        ];
        $fileMimeTypes = [
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip']
        ];

        return [
            'resolution_abyip' => [
                'title' => 'SK Resolution Approving the ABYIP ' . (int) $year,
                'kind' => 'photo',
                'maxFiles' => 5,
                'statusField' => 'resolution_abyip_status',
                'extensions' => array_keys($photoMimeTypes),
                'mimeTypes' => $photoMimeTypes
            ],
            'resolution_cbydp' => [
                'title' => 'SK Resolution Approving the CBYDP ' . (int) $year . '–' . (int) $year + 2,
                'kind' => 'photo',
                'maxFiles' => 5,
                'statusField' => 'resolution_cbydp_status',
                'extensions' => array_keys($photoMimeTypes),
                'mimeTypes' => $photoMimeTypes
            ],
            'cbydp' => [
                'title' => 'Comprehensive Barangay Youth Development Plan (CBYDP) ' . (int) $year . '–' . (int) $year + 2,
                'kind' => 'file',
                'maxFiles' => 1,
                'statusField' => 'cbydp_status',
                'extensions' => array_keys($fileMimeTypes),
                'mimeTypes' => $fileMimeTypes
            ],
            'abyip' => [
                'title' => 'Annual Barangay Youth Investment Program (ABYIP) ' . (int) $year,
                'kind' => 'file',
                'maxFiles' => 1,
                'statusField' => 'abyip_status',
                'extensions' => array_keys($fileMimeTypes),
                'mimeTypes' => $fileMimeTypes
            ],
            'annual_budget' => [
                'title' => 'SK Annual Budget ' . (int) $year,
                'kind' => 'file',
                'maxFiles' => 1,
                'statusField' => 'annual_budget_status',
                'extensions' => array_keys($fileMimeTypes),
                'mimeTypes' => $fileMimeTypes
            ],
            'annex_b' => [
                'title' => 'Annex B From Barangay',
                'kind' => 'photo',
                'maxFiles' => 5,
                'statusField' => 'annex_b_status',
                'extensions' => array_keys($photoMimeTypes),
                'mimeTypes' => $photoMimeTypes
            ],
            'transmittal' => [
                'title' => 'Transmittal to LYDO',
                'kind' => 'photo',
                'maxFiles' => 5,
                'statusField' => 'transmittal_status',
                'extensions' => array_keys($photoMimeTypes),
                'mimeTypes' => $photoMimeTypes
            ],
            'annex_e' => [
                'title' => 'Annex E SK Honorarium',
                'kind' => 'photo',
                'maxFiles' => 5,
                'statusField' => 'annex_e_status',
                'extensions' => array_keys($photoMimeTypes),
                'mimeTypes' => $photoMimeTypes
            ]
        ];
    }

    public static function findAttachment($directory, $document, $year) {
        $attachments = self::findAttachments($directory, $document, $year);
        return empty($attachments) ? false : $attachments[count($attachments) - 1];
    }

    public static function findAttachments($directory, $document, $year) {
        $documents = self::attachments($year);
        if (!isset($documents[$document]) || !is_dir($directory)) {
            return [];
        }

        $attachmentDirectory = $directory . DIRECTORY_SEPARATOR . 'attachments';
        $attachments = [];
        foreach ($documents[$document]['extensions'] as $extension) {
            $matches = glob($attachmentDirectory . DIRECTORY_SEPARATOR . $document . '-*.' . $extension);
            if ($matches === false) {
                continue;
            }
            foreach ($matches as $path) {
                if (!is_file($path) || is_link($path)) {
                    continue;
                }
                $modifiedAt = filemtime($path);
                if ($modifiedAt !== false) {
                    $attachments[] = ['path' => $path, 'modifiedAt' => $modifiedAt];
                }
            }
        }

        usort($attachments, static function($left, $right) {
            return $left['modifiedAt'] <=> $right['modifiedAt'];
        });
        return array_column($attachments, 'path');
    }

    public static function folderYear($folder, $defaultYear) {
        if (is_string($folder) &&
            preg_match('/(?:^|\D)(\d{4})(?:\D|$)/', $folder, $matches) &&
            (int) $matches[1] >= 2000 && (int) $matches[1] <= 2150) {
            return (int) $matches[1];
        }
        return (int) $defaultYear;
    }

    public static function projectYear($project) {
        $startDate = $project['start_date'] ?? null;
        if (is_string($startDate) && preg_match('/^(\d{4})/', $startDate, $matches)) {
            $year = (int) $matches[1];
            if ($year >= 2000 && $year <= 2150) {
                return $year;
            }
        }

        $abyipCode = $project['abyip_code'] ?? null;
        if (is_string($abyipCode) &&
            preg_match('/(?:^|\D)(\d{4})(?:\D|$)/', $abyipCode, $matches)) {
            $year = (int) $matches[1];
            if ($year >= 2000 && $year <= 2150) {
                return $year;
            }
        }

        $createdAt = $project['created_at'] ?? null;
        if (is_string($createdAt) && preg_match('/^(\d{4})/', $createdAt, $matches)) {
            $year = (int) $matches[1];
            if ($year >= 2000 && $year <= 2150) {
                return $year;
            }
        }

        return null;
    }
}
