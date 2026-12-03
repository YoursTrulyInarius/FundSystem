<?php
$annual_templates = [
    'abyip' => [
        'title' => 'Annual Barangay Youth Investment Program (ABYIP)',
        'file' => 'ABYIP-2025.xlsx',
        'sheets' => ['ABYIP'],
        'pages' => [
            ['sheet' => 'ABYIP', 'label' => 'Page 01', 'startRow' => 1, 'endRow' => 25],
            ['sheet' => 'ABYIP', 'label' => 'Page 02', 'startRow' => 26, 'endRow' => 52],
            ['sheet' => 'ABYIP', 'label' => 'Page 03', 'startRow' => 53, 'endRow' => 78],
            ['sheet' => 'ABYIP', 'label' => 'Page 04', 'startRow' => 79, 'endRow' => 104]
        ],
        'tableCopies' => [
            [
                'id' => 'abyip-page-01',
                'pageLabel' => 'Page 01',
                'sheet' => 'ABYIP',
                'sourceStartRow' => 12,
                'sourceEndRow' => 20,
                'headerRows' => [12, 13],
                'insertAfterSource' => true,
                'gapRows' => 4,
                'copies' => 6
            ],
            [
                'id' => 'abyip-page-02',
                'pageLabel' => 'Page 02',
                'sheet' => 'ABYIP',
                'sourceStartRow' => 37,
                'sourceEndRow' => 40,
                'headerRows' => [37, 38],
                'insertAfterSource' => true,
                'gapRows' => 4,
                'copies' => 6
            ],
            [
                'id' => 'abyip-page-03',
                'pageLabel' => 'Page 03',
                'sheet' => 'ABYIP',
                'sourceStartRow' => 64,
                'sourceEndRow' => 70,
                'headerRows' => [64, 65],
                'insertAfterSource' => true,
                'gapRows' => 4,
                'copies' => 6
            ],
            [
                'id' => 'abyip-page-04',
                'pageLabel' => 'Page 04',
                'sheet' => 'ABYIP',
                'sourceStartRow' => 90,
                'sourceEndRow' => 99,
                'headerRows' => [90, 91],
                'insertAfterSource' => true,
                'gapRows' => 4,
                'copies' => 6,
                'legacyCopyRowCount' => 15
            ]
        ]
    ],
    'annual_budget' => [
        'title' => 'Annual SK Budget',
        'file' => 'ANNUAL-SK-BUDGET-2025.xlsx',
        'sheets' => ['SK Plan Page 01', 'SK Plan Page 02'],
        'tableCopies' => [
            [
                'id' => 'budget-page-02',
                'pageLabel' => 'SK Plan Page 02',
                'sheet' => 'SK Plan Page 02',
                'sourceStartRow' => 40,
                'sourceEndRow' => 79,
                'insertAfterSource' => true,
                'gapRows' => 4,
                'copies' => 2,
                'legacyCopyRowCount' => 40
            ]
        ]
    ],
    'cbydp' => [
        'title' => 'Comprehensive Barangay Youth Development Plan (CBYDP)',
        'file' => 'CBDYBP-2025.xlsx',
        'sheets' => ['CBYDP'],
        'pages' => [
            ['sheet' => 'CBYDP', 'label' => 'Page 01', 'startRow' => 1, 'endRow' => 27],
            ['sheet' => 'CBYDP', 'label' => 'Page 02', 'startRow' => 28, 'endRow' => 53],
            ['sheet' => 'CBYDP', 'label' => 'Page 03', 'startRow' => 54, 'endRow' => 76],
            ['sheet' => 'CBYDP', 'label' => 'Page 04', 'startRow' => 77, 'endRow' => 102]
        ],
        'tableCopies' => [
            [
                'id' => 'cbydp-page-01',
                'pageLabel' => 'Page 01',
                'sheet' => 'CBYDP',
                'sourceStartRow' => 12,
                'sourceEndRow' => 20,
                'headerRows' => [12, 13],
                'insertAfterSource' => true,
                'gapRows' => 4,
                'copies' => 6
            ],
            [
                'id' => 'cbydp-page-02',
                'pageLabel' => 'Page 02',
                'sheet' => 'CBYDP',
                'sourceStartRow' => 39,
                'sourceEndRow' => 42,
                'headerRows' => [39, 40],
                'insertAfterSource' => true,
                'gapRows' => 4,
                'copies' => 6
            ],
            [
                'id' => 'cbydp-page-03',
                'pageLabel' => 'Page 03',
                'sheet' => 'CBYDP',
                'sourceStartRow' => 64,
                'sourceEndRow' => 68,
                'headerRows' => [64, 65],
                'insertAfterSource' => true,
                'gapRows' => 4,
                'copies' => 6
            ],
            [
                'id' => 'cbydp-page-04',
                'pageLabel' => 'Page 04',
                'sheet' => 'CBYDP',
                'sourceStartRow' => 89,
                'sourceEndRow' => 98,
                'headerRows' => [89, 90],
                'insertAfterSource' => true,
                'gapRows' => 4,
                'copies' => 6,
                'legacyCopyRowCount' => 13
            ]
        ]
    ]
];
$annual_config = [
    'folder' => $selectedFolder,
    'workbookYear' => $workbookYear,
    'csrfToken' => $_SESSION['annual_csrf_token'],
    'barangay' => $workspaceBarangay,
    'readOnly' => $isReadOnly,
    'basePath' => $GLOBALS['base_path'] ?? '/',
    'savedForms' => $savedForms,
    'templates' => $annual_templates
];
?>

<style>
    .annual-sheet-table {
        border-collapse: collapse;
        table-layout: fixed;
        background: #fff;
        color: #111;
    }

    .annual-sheet-cell {
        box-sizing: border-box;
        min-width: 0;
        padding: 2px 3px;
        border: 1px solid #d1d5db;
        color: #111;
        font: 10pt Arial, sans-serif;
        line-height: 1.15;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        position: relative;
    }

    .annual-sheet-cell::before,
    .annual-sheet-cell::after {
        position: absolute;
        z-index: 3;
        content: "";
    }

    .annual-sheet-cell::before {
        right: 0;
        bottom: -3px;
        left: 0;
        height: 6px;
        cursor: row-resize;
    }

    .annual-sheet-cell::after {
        top: 0;
        right: -3px;
        bottom: 0;
        width: 6px;
        cursor: col-resize;
    }

    .annual-sheet-column-header,
    .annual-sheet-row-header,
    .annual-sheet-corner {
        position: relative;
        background: #f1f5f9;
        color: #475569;
        font: 600 11px Arial, sans-serif;
        text-align: center;
        user-select: none;
    }

    .annual-sheet-column-header {
        height: 26px;
        border: 1px solid #cbd5e1;
    }

    .annual-sheet-row-header,
    .annual-sheet-corner {
        width: 48px;
        min-width: 48px;
        border: 1px solid #cbd5e1;
    }

    .annual-sheet-column-header::after,
    .annual-sheet-row-header::after {
        position: absolute;
        z-index: 3;
        content: "";
    }

    .annual-sheet-column-header::after {
        top: 0;
        right: -3px;
        bottom: 0;
        width: 6px;
        cursor: col-resize;
    }

    .annual-sheet-row-header::after {
        right: 0;
        bottom: -3px;
        left: 0;
        height: 6px;
        cursor: row-resize;
    }

    .annual-sheet-cell:focus {
        outline: 2px solid #2563eb;
        outline-offset: -2px;
        z-index: 2;
    }

    .annual-sheet-cell.is-selected {
        box-shadow: inset 0 0 0 2px #2563eb;
    }

    .annual-sheet-cell[data-formula="true"] {
        cursor: not-allowed;
    }

    .annual-read-only .annual-sheet-cell::before,
    .annual-read-only .annual-sheet-cell::after,
    .annual-read-only .annual-sheet-column-header::after,
    .annual-read-only .annual-sheet-row-header::after {
        display: none;
    }

    .annual-read-only .annual-sheet-cell {
        cursor: default;
    }

    .annual-sheet-image-layer {
        position: absolute;
        top: 0;
        left: 0;
        z-index: 1;
        pointer-events: none;
    }

    .annual-sheet-image-layer img {
        position: absolute;
        object-fit: contain;
    }
</style>

<section id="annualWorkspace" class="mx-auto max-w-7xl space-y-6 <?= $isReadOnly ? 'annual-read-only' : '' ?>">
    <?php if ($isReadOnly && $workspaceUserId === null): ?>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-blue-700">SK Federation · view only</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">SK Council Annual Records</h1>
                <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">Browse saved annual folders and workbook drafts from every SK Council. Federation access cannot change, create, or delete records.</p>
            </div>
        </div>

        <?php if ($federationLoadError !== ''): ?>
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                <?= htmlspecialchars($federationLoadError, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php else: ?>
            <?php
                $federationFolderCount = 0;
                $federationDraftCount = 0;
                foreach ($federationWorkspaces as $workspace) {
                    $federationFolderCount += count($workspace['folders']);
                    $federationDraftCount += $workspace['draftCount'];
                }
            ?>
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">SK Councils</p>
                    <p class="mt-2 text-2xl font-bold text-slate-900"><?= count($federationWorkspaces) ?></p>
                    <p class="mt-1 text-xs text-slate-500">Available to review</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Annual folders</p>
                    <p class="mt-2 text-2xl font-bold text-slate-900"><?= $federationFolderCount ?></p>
                    <p class="mt-1 text-xs text-slate-500">Across all councils</p>
                </div>
                <div class="rounded-xl border border-blue-100 bg-blue-50/70 p-4 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Saved drafts</p>
                    <p class="mt-2 text-2xl font-bold text-blue-950"><?= $federationDraftCount ?></p>
                    <p class="mt-1 text-xs text-blue-800">Annual workbooks saved by councils</p>
                </div>
            </div>

            <?php if (empty($federationWorkspaces)): ?>
                <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
                    <h2 class="text-lg font-bold text-slate-900">No SK Council accounts found</h2>
                    <p class="mt-1 text-sm text-slate-500">Annual records will appear here when SK Council accounts are available.</p>
                </div>
            <?php else: ?>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="SK Council annual workspaces">
                    <?php foreach ($federationWorkspaces as $workspace): ?>
                        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">SK Council</p>
                            <h2 class="mt-1 text-lg font-bold text-slate-900">
                                <?= htmlspecialchars($workspace['barangay'] ?: $workspace['name'], ENT_QUOTES, 'UTF-8') ?>
                            </h2>
                            <?php if ($workspace['barangay'] !== '' && $workspace['name'] !== ''): ?>
                                <p class="mt-1 text-xs text-slate-500"><?= htmlspecialchars($workspace['name'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                            <div class="mt-4 flex items-baseline justify-between border-t border-slate-100 pt-4">
                                <span class="text-sm font-semibold text-slate-700">Annual folders</span>
                                <span class="text-sm font-bold text-slate-900"><?= count($workspace['folders']) ?></span>
                            </div>
                            <?php if (empty($workspace['folders'])): ?>
                                <p class="mt-3 text-sm text-slate-500">No annual folders available yet.</p>
                            <?php else: ?>
                                <ul class="mt-3 space-y-2">
                                    <?php foreach ($workspace['folders'] as $folder): ?>
                                        <li class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2">
                                            <span class="min-w-0 truncate text-sm font-medium text-slate-700"><?= htmlspecialchars($folder['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <a href="annual?owner_id=<?= (int) $workspace['userId'] ?>&amp;folder=<?= rawurlencode($folder['name']) ?>#annualFolderContents" class="shrink-0 text-sm font-semibold text-blue-700 hover:text-blue-900">
                                                View
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <p class="mt-4 border-t border-slate-100 pt-3 text-xs text-slate-500">
                                <?= (int) $workspace['draftCount'] ?> saved <?= $workspace['draftCount'] === 1 ? 'workbook' : 'workbooks' ?>
                            </p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php else: ?>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex items-start gap-4">
            <div class="hidden h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-blue-100 text-blue-800 sm:flex">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13H7a2 2 0 01-2-2V5a2 2 0 012-2zm7 0v5h5M9 13h6m-6 4h6"/>
                </svg>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-blue-700"><?= $isReadOnly ? 'SK Federation · view only' : 'SK Council workspace' ?></p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Annual Documents</h1>
                <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600"><?= $isReadOnly
                    ? 'Review the saved annual documents for ' . htmlspecialchars($workspaceBarangay ?: $workspaceAccountName, ENT_QUOTES, 'UTF-8') . '. Editing and document changes are disabled.'
                    : 'Keep each year’s planning documents together. Open a folder to continue editing, check saved drafts, or export a workbook.' ?></p>
            </div>
        </div>
        <?php if ($isReadOnly): ?>
            <a href="annual" class="inline-flex shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">All SK Councils</a>
        <?php else: ?>
        <button type="button" id="createAnnualFolderButton" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-amber-400 px-4 py-2.5 text-sm font-bold text-slate-900 shadow-sm transition hover:bg-amber-300 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:ring-offset-2">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m7-7H5"/></svg>
            Create Folder
        </button>
        <?php endif; ?>
    </div>

    <div id="annualPageAlert" class="hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite"></div>

    <div class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Workspace folders</p>
            <p class="mt-2 text-2xl font-bold text-slate-900"><?= count($folders) ?></p>
            <p class="mt-1 text-xs text-slate-500"><?= $isReadOnly ? 'For this SK Council' : 'Organized for your annual plans' ?></p>
        </div>
        <div class="rounded-xl border border-blue-100 bg-blue-50/70 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Saved drafts</p>
            <p class="mt-2 text-2xl font-bold text-blue-950"><?= $totalSavedDrafts ?></p>
            <p class="mt-1 text-xs text-blue-800"><?= $isReadOnly ? 'Saved by this SK Council' : 'Drafts across all folders' ?></p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Forms per folder</p>
            <p class="mt-2 text-2xl font-bold text-slate-900"><?= count($annual_templates) ?></p>
            <p class="mt-1 text-xs text-slate-500">ABYIP, Annual SK Budget, and CBYDP</p>
        </div>
    </div>

    <?php if (empty($folders)): ?>
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-blue-50 text-blue-700">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            </div>
            <h2 class="mt-4 text-lg font-bold text-slate-900">No annual folders yet</h2>
            <p class="mt-1 text-sm text-slate-500"><?= $isReadOnly ? 'This SK Council has not created annual folders yet.' : 'Create a folder to start filling the annual documents.' ?></p>
        </div>
    <?php else: ?>
        <div>
            <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 class="text-lg font-bold text-slate-900"><?= $isReadOnly ? 'Annual folders' : 'Your workspaces' ?></h2>
                    <p class="mt-1 text-sm text-slate-500"><?= $isReadOnly ? 'Review this council’s saved-draft status.' : 'See each folder’s saved-draft status before opening it.' ?></p>
                </div>
                <span class="text-xs font-medium text-slate-500"><?= count($folders) ?> <?= count($folders) === 1 ? 'folder' : 'folders' ?></span>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Annual folders">
                <?php foreach ($folders as $folder): ?>
                    <?php
                        $draftCount = count(array_filter($folderDrafts[$folder] ?? []));
                        $isSelected = $folder === $selectedFolder;
                    ?>
                    <article class="rounded-2xl border <?= $isSelected ? 'border-blue-300 bg-blue-50/50 ring-2 ring-blue-100' : 'border-slate-200 bg-white' ?> p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                        <div class="flex items-start gap-3">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl <?= $isSelected ? 'bg-blue-100 text-blue-800' : 'bg-slate-100 text-slate-600' ?>">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 7a2 2 0 012-2h5l2 2h7a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"/>
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Annual folder</p>
                                <h3 class="mt-1 truncate text-base font-bold text-slate-900" title="<?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>
                                </h3>
                            </div>
                            <?php if ($isSelected): ?>
                                <span class="rounded-full bg-blue-100 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-blue-800">Open</span>
                            <?php endif; ?>
                        </div>

                        <div class="mt-4 flex items-baseline justify-between border-t border-slate-100 pt-4">
                            <span class="text-sm font-semibold text-slate-700">Draft progress</span>
                            <span class="text-sm font-bold <?= $draftCount > 0 ? 'text-blue-800' : 'text-slate-500' ?>">
                                <?= $draftCount ?> <span class="font-medium text-slate-500">/ <?= count($annual_templates) ?> saved</span>
                            </span>
                        </div>
                        <div class="mt-3 space-y-2">
                            <?php foreach ($annual_templates as $key => $template): ?>
                                <?php $hasDraft = !empty($folderDrafts[$folder][$key]); ?>
                                <div class="flex items-center justify-between gap-3 text-xs">
                                    <span class="min-w-0 truncate font-medium text-slate-700">
                                        <?= htmlspecialchars($template['title'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <span class="inline-flex shrink-0 items-center gap-1.5 <?= $hasDraft ? 'text-emerald-700' : 'text-slate-400' ?>">
                                        <span class="h-1.5 w-1.5 rounded-full <?= $hasDraft ? 'bg-emerald-500' : 'bg-slate-300' ?>" aria-hidden="true"></span>
                                        <?= $hasDraft ? 'Draft saved' : 'Not started' ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="mt-5 flex items-center gap-2 border-t border-slate-100 pt-4">
                            <a href="annual?<?= $isReadOnly ? 'owner_id=' . (int) $workspaceUserId . '&amp;' : '' ?>folder=<?= rawurlencode($folder) ?>#annualFolderContents" class="inline-flex flex-1 items-center justify-center gap-2 rounded-lg bg-slate-900 px-3 py-2 text-sm font-semibold text-white transition hover:bg-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                                <?= $isReadOnly ? 'View folder' : 'Open folder' ?>
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-7-7l7 7-7 7"/>
                                </svg>
                            </a>
                            <?php if (!$isReadOnly): ?>
                                <button type="button" class="annual-rename-folder rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-600 transition hover:border-blue-300 hover:text-blue-700" data-folder="<?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>">
                                    Rename
                                </button>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($selectedFolder !== ''): ?>
            <section id="annualFolderContents" class="scroll-mt-24 space-y-4" aria-labelledby="annualFolderContentsTitle">
                <div>
                    <h2 id="annualFolderContentsTitle" class="text-lg font-bold text-slate-900">
                        Documents in <?= htmlspecialchars($selectedFolder, ENT_QUOTES, 'UTF-8') ?>
                    </h2>
                    <p class="mt-1 text-sm text-slate-500"><?= $isReadOnly ? 'Choose a saved document to view it. Changes are disabled.' : 'Choose a document below to open and edit it.' ?></p>
                </div>
                <div class="rounded-2xl border border-blue-100 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                    <strong><?= htmlspecialchars($selectedFolder, ENT_QUOTES, 'UTF-8') ?> folder</strong>
                    <span class="ml-1"><?= $isReadOnly
                        ? '— this workbook is available for viewing only.'
                        : '— the sample entries in the source workbooks are cleared when you start editing. Save your drafts here, then export each completed workbook to Excel.' ?></span>
                </div>

                <div class="grid gap-4 lg:grid-cols-3">
                    <?php foreach ($annual_templates as $key => $template): ?>
                        <?php $hasSavedForm = isset($savedForms[$key]); ?>
                        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-100 text-slate-700">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13H7a2 2 0 01-2-2V5a2 2 0 012-2zm7 0v5h5M9 13h6m-6 4h6"/></svg>
                            </div>
                            <h2 class="mt-4 min-h-12 text-base font-bold text-slate-900"><?= htmlspecialchars($template['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                            <p class="mt-1 text-xs text-slate-500">Template: <?= htmlspecialchars($template['file'], ENT_QUOTES, 'UTF-8') ?></p>
                            <button type="button" class="annual-open-workbook mt-5 inline-flex w-full items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-blue-400 hover:text-blue-700 disabled:cursor-not-allowed disabled:opacity-50" data-form="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" <?= $isReadOnly && !$hasSavedForm ? 'disabled' : '' ?>>
                                <?= $isReadOnly ? ($hasSavedForm ? 'View Workbook' : 'No Saved Draft') : 'Fill in System' ?>
                            </button>
                            <p class="mt-3 text-center text-xs text-slate-500" id="annualFormStatus-<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>">
                                <?= $hasSavedForm ? 'Draft saved' : 'Not started' ?>
                            </p>
                        </article>
                    <?php endforeach; ?>
                </div>

            </section>

            <section id="annualEditor" class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-label="Annual workbook editor">
                <div class="border-b border-slate-200 bg-slate-50 p-4 sm:p-5">
                    <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wide text-blue-700"><?= $isReadOnly ? 'Viewing' : 'Editing' ?> <?= htmlspecialchars($selectedFolder, ENT_QUOTES, 'UTF-8') ?></p>
                            <h2 id="annualEditorTitle" class="mt-1 text-lg font-bold text-slate-900"></h2>
                            <p class="mt-1 text-xs text-slate-500"><?= $isReadOnly
                                ? 'This workbook is read-only. You can review its contents, but cannot edit, resize, or export it.'
                                : 'Edit cells directly. Formula cells remain locked. Export uses the original Excel workbook so its formatting and other workbook assets are preserved.' ?></p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <?php if (!$isReadOnly): ?>
                            <button type="button" id="annualSaveButton" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">Save Draft</button>
                            <button type="button" id="annualExportButton" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Export to Excel</button>
                            <?php endif; ?>
                            <button type="button" id="annualCloseButton" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">Close</button>
                        </div>
                    </div>
                    <div id="annualEditorAlert" class="mt-3 hidden rounded-lg border px-3 py-2 text-sm" role="status" aria-live="polite"></div>
                    <div id="annualSheetTabs" class="mt-4 flex gap-2 overflow-x-auto pb-1"></div>
                    <?php if (!$isReadOnly): ?>
                    <div class="mt-3 flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white p-3">
                        <div class="flex flex-wrap gap-2">
                            <button type="button" id="annualAddTableButton" class="rounded-md border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-800 hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50" disabled>Add another table</button>
                            <button type="button" id="annualAddRowAboveButton" class="rounded-md border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Add row above</button>
                            <button type="button" id="annualAddRowButton" class="rounded-md border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Add row below</button>
                            <button type="button" id="annualAddColumnBeforeButton" class="rounded-md border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Add column left</button>
                            <button type="button" id="annualAddColumnAfterButton" class="rounded-md border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Add column right</button>
                            <button type="button" id="annualClearCellButton" class="rounded-md border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Clear selected cell</button>
                            <button type="button" id="annualDeleteRowButton" class="rounded-md border border-red-200 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-50">Delete selected row</button>
                            <button type="button" id="annualDeleteColumnButton" class="rounded-md border border-red-200 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-50">Delete selected column</button>
                        </div>
                        <span class="text-xs text-slate-500">Select a cell to edit its row or column. Clearing keeps the cell formatting; deleting a row or column asks for confirmation. Drag any line to resize.</span>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="overflow-auto p-3 sm:p-5" style="max-height: 70vh;">
                    <div id="annualSheetContainer" class="annual-sheet min-w-max"></div>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
    <?php endif; ?>
</section>

<div id="annualRenameModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="annualRenameTitle">
    <div class="absolute inset-0 bg-slate-900/50" data-close-rename></div>
    <form id="annualRenameForm" class="relative w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
        <h2 id="annualRenameTitle" class="text-lg font-bold text-slate-900">Rename folder</h2>
        <p class="mt-1 text-sm text-slate-500">Choose any folder name. Avoid characters that are not allowed in file names.</p>
        <input type="hidden" name="old_name" id="annualRenameOldName">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['annual_csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
        <label for="annualRenameNewName" class="mt-4 mb-1 block text-xs font-bold uppercase tracking-wide text-slate-500">Folder name</label>
        <input id="annualRenameNewName" name="new_name" type="text" maxlength="80" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-100">
        <div id="annualRenameAlert" class="hidden" role="alert" aria-live="assertive"></div>
        <div class="mt-5 flex justify-end gap-2">
            <button type="button" data-close-rename class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Rename</button>
        </div>
    </form>
</div>

<script>
window.annualWorkspaceConfig = <?= json_encode($annual_config, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/jszip@3.10.1/dist/jszip.min.js" defer></script>
<script src="assets/js/annual-editor.js?v=annual-table-copies-10" defer></script>
