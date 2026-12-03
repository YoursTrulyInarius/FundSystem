(function () {
    'use strict';

    const config = window.annualWorkspaceConfig;
    if (!config) return;

    const editor = document.getElementById('annualEditor');
    const sheetTabs = document.getElementById('annualSheetTabs');
    const sheetContainer = document.getElementById('annualSheetContainer');
    const editorTitle = document.getElementById('annualEditorTitle');
    const editorAlert = document.getElementById('annualEditorAlert');
    const pageAlert = document.getElementById('annualPageAlert');
    const saveButton = document.getElementById('annualSaveButton');
    const exportButton = document.getElementById('annualExportButton');
    const addTableButton = document.getElementById('annualAddTableButton');
    const addRowAboveButton = document.getElementById('annualAddRowAboveButton');
    const addRowButton = document.getElementById('annualAddRowButton');
    const addColumnBeforeButton = document.getElementById('annualAddColumnBeforeButton');
    const addColumnAfterButton = document.getElementById('annualAddColumnAfterButton');
    const clearCellButton = document.getElementById('annualClearCellButton');
    const deleteRowButton = document.getElementById('annualDeleteRowButton');
    const deleteColumnButton = document.getElementById('annualDeleteColumnButton');
    const createFolderButton = document.getElementById('createAnnualFolderButton');
    const renameModal = document.getElementById('annualRenameModal');
    const renameForm = document.getElementById('annualRenameForm');
    const spreadsheetNamespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const officeRelationshipNamespace = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const packageRelationshipNamespace = 'http://schemas.openxmlformats.org/package/2006/relationships';
    const drawingNamespace = 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing';
    const drawingMainNamespace = 'http://schemas.openxmlformats.org/drawingml/2006/main';
    const state = {
        formKey: '',
        workbook: null,
        sourceBuffer: null,
        edits: {},
        formulaCacheClears: new Set(),
        visibleSheets: [],
        visiblePages: [],
        currentPageIndex: 0,
        styleDefinitions: [],
        cellStyleIds: {},
        unfilledStyleIds: {},
        unfilledStyleSources: {},
        imagesBySheet: {},
        originalValues: {},
        currentSheet: '',
        layoutChanges: {},
        selectedCell: null
    };

    function parseXml(xml, description) {
        const document = new DOMParser().parseFromString(xml, 'application/xml');
        if (document.getElementsByTagName('parsererror').length) {
            throw new Error('Unable to read ' + description + '.');
        }
        return document;
    }

    function resolveZipPath(baseDirectory, target) {
        const parts = (target.startsWith('/') ? target.slice(1) : baseDirectory + '/' + target).split('/');
        const resolved = [];
        parts.forEach((part) => {
            if (!part || part === '.') return;
            if (part === '..') {
                resolved.pop();
                return;
            }
            resolved.push(part);
        });
        return resolved.join('/');
    }

    function getSheetPathMap(workbookDocument, relationshipsDocument) {
        const relationships = new Map();
        Array.from(relationshipsDocument.getElementsByTagNameNS(packageRelationshipNamespace, 'Relationship')).forEach((item) => {
            relationships.set(item.getAttribute('Id'), item.getAttribute('Target'));
        });

        const sheetPaths = new Map();
        Array.from(workbookDocument.getElementsByTagNameNS(spreadsheetNamespace, 'sheet')).forEach((sheet) => {
            const name = sheet.getAttribute('name');
            const relationshipId = sheet.getAttributeNS(officeRelationshipNamespace, 'id');
            const target = relationships.get(relationshipId);
            if (!target) throw new Error('Unable to locate worksheet "' + name + '" in the Excel file.');
            sheetPaths.set(name, resolveZipPath('xl', target));
        });
        return sheetPaths;
    }

    function getThemeColors(themeDocument) {
        const themeNamespace = 'http://schemas.openxmlformats.org/drawingml/2006/main';
        const colorScheme = themeDocument.getElementsByTagNameNS(themeNamespace, 'clrScheme')[0];
        if (!colorScheme) return [];
        const themeSlots = ['lt1', 'dk1', 'lt2', 'dk2', 'accent1', 'accent2', 'accent3', 'accent4',
            'accent5', 'accent6', 'hlink', 'folHlink'];
        return themeSlots.map((slot) => {
            const themeColor = Array.from(colorScheme.children).find((child) => child.localName === slot);
            if (!themeColor) return null;
            const color = themeColor.firstElementChild;
            if (!color) return null;
            return color.getAttribute('lastClr') || color.getAttribute('val') || null;
        });
    }

    function tintColor(hex, tint) {
        if (!tint) return '#' + hex;
        const channels = [0, 2, 4].map((offset) => parseInt(hex.slice(offset, offset + 2), 16));
        const tinted = channels.map((channel) => {
            const value = tint < 0 ? channel * (1 + tint) : channel * (1 - tint) + 255 * tint;
            return Math.max(0, Math.min(255, Math.round(value))).toString(16).padStart(2, '0');
        });
        return '#' + tinted.join('');
    }

    function readXmlColor(colorElement, themeColors, indexedColors) {
        if (!colorElement) return null;
        let hex = '';
        if (colorElement.hasAttribute('rgb')) {
            hex = colorElement.getAttribute('rgb').slice(-6);
        } else if (colorElement.hasAttribute('theme')) {
            hex = themeColors[Number(colorElement.getAttribute('theme'))] || '';
        } else if (colorElement.hasAttribute('indexed')) {
            const index = Number(colorElement.getAttribute('indexed'));
            hex = indexedColors[index] || (index === 64 ? '000000' : index === 65 ? 'FFFFFF' : '');
        }
        if (!/^[0-9A-F]{6}$/i.test(hex)) return null;
        return tintColor(hex, Number(colorElement.getAttribute('tint') || 0));
    }

    function isEnabledFlag(parent, name) {
        const flag = parent.getElementsByTagNameNS(spreadsheetNamespace, name)[0];
        return Boolean(flag && (!flag.hasAttribute('val') || !/^(0|false|none)$/i.test(flag.getAttribute('val'))));
    }

    function buildStyleDefinitions(stylesDocument, themeColors) {
        const fonts = Array.from(stylesDocument.getElementsByTagNameNS(spreadsheetNamespace, 'fonts')[0].children);
        const fills = Array.from(stylesDocument.getElementsByTagNameNS(spreadsheetNamespace, 'fills')[0].children);
        const borders = Array.from(stylesDocument.getElementsByTagNameNS(spreadsheetNamespace, 'borders')[0].children);
        const cellFormats = Array.from(stylesDocument.getElementsByTagNameNS(spreadsheetNamespace, 'cellXfs')[0].children);
        const indexedColors = [];
        const indexedColorList = stylesDocument.getElementsByTagNameNS(spreadsheetNamespace, 'indexedColors')[0];
        if (indexedColorList) {
            Array.from(indexedColorList.getElementsByTagNameNS(spreadsheetNamespace, 'rgbColor')).forEach((color) => {
                indexedColors.push(color.getAttribute('rgb').slice(-6));
            });
        }

        const borderStyleNames = {
            thin: '1px solid',
            medium: '2px solid',
            thick: '3px solid',
            double: '3px double',
            dashed: '1px dashed',
            dotted: '1px dotted',
            hair: '1px dotted',
            dashDot: '1px dashed',
            dashDotDot: '1px dashed',
            mediumDashed: '2px dashed',
            mediumDashDot: '2px dashed',
            mediumDashDotDot: '2px dashed',
            slantDashDot: '1px dashed'
        };

        return cellFormats.map((format) => {
            const css = {};
            const font = fonts[Number(format.getAttribute('fontId') || 0)];
            if (font) {
                const size = font.getElementsByTagNameNS(spreadsheetNamespace, 'sz')[0];
                const name = font.getElementsByTagNameNS(spreadsheetNamespace, 'name')[0];
                const color = font.getElementsByTagNameNS(spreadsheetNamespace, 'color')[0];
                if (size) css.fontSize = size.getAttribute('val') + 'pt';
                if (name) css.fontFamily = '"' + name.getAttribute('val') + '", Arial, sans-serif';
                if (isEnabledFlag(font, 'b')) css.fontWeight = 'bold';
                if (isEnabledFlag(font, 'i')) css.fontStyle = 'italic';
                if (isEnabledFlag(font, 'u')) css.textDecoration = 'underline';
                if (isEnabledFlag(font, 'strike')) css.textDecoration = 'line-through';
                const colorValue = readXmlColor(color, themeColors, indexedColors);
                if (colorValue) css.color = colorValue;
            }

            const fill = fills[Number(format.getAttribute('fillId') || 0)];
            const pattern = fill && fill.getElementsByTagNameNS(spreadsheetNamespace, 'patternFill')[0];
            if (pattern && pattern.getAttribute('patternType') === 'solid') {
                const color = readXmlColor(pattern.getElementsByTagNameNS(spreadsheetNamespace, 'fgColor')[0], themeColors, indexedColors);
                if (color) css.backgroundColor = color;
            }

            const border = borders[Number(format.getAttribute('borderId') || 0)];
            if (border) {
                ['left', 'right', 'top', 'bottom'].forEach((side) => {
                    const edge = border.getElementsByTagNameNS(spreadsheetNamespace, side)[0];
                    if (!edge || !edge.getAttribute('style')) return;
                    const color = readXmlColor(edge.getElementsByTagNameNS(spreadsheetNamespace, 'color')[0], themeColors, indexedColors) || '#000000';
                    css['border' + side.charAt(0).toUpperCase() + side.slice(1)] =
                        (borderStyleNames[edge.getAttribute('style')] || '1px solid') + ' ' + color;
                });
            }

            const alignment = format.getElementsByTagNameNS(spreadsheetNamespace, 'alignment')[0];
            if (alignment) {
                const horizontal = alignment.getAttribute('horizontal');
                const vertical = alignment.getAttribute('vertical');
                if (horizontal === 'centerContinuous') css.textAlign = 'center';
                else if (['left', 'center', 'right', 'justify'].includes(horizontal)) css.textAlign = horizontal;
                if (vertical === 'center') css.verticalAlign = 'middle';
                else if (vertical === 'top' || vertical === 'bottom') css.verticalAlign = vertical;
                if (alignment.getAttribute('wrapText') === '1') css.whiteSpace = 'pre-wrap';
                if (Number(alignment.getAttribute('indent')) > 0) {
                    css.paddingLeft = (3 + Number(alignment.getAttribute('indent')) * 8) + 'px';
                }
            }
            return css;
        });
    }

    function removeAnnualBudgetSolidFills(stylesDocument) {
        if (state.formKey !== 'annual_budget') return;
        const fills = Array.from(stylesDocument.getElementsByTagNameNS(spreadsheetNamespace, 'fill'));
        const targetFillIds = new Set();
        fills.forEach((fill, fillId) => {
            const pattern = fill.getElementsByTagNameNS(spreadsheetNamespace, 'patternFill')[0];
            if (!pattern || pattern.getAttribute('patternType') !== 'solid') return;
            targetFillIds.add(fillId);
        });
        const cellFormats = Array.from(stylesDocument.getElementsByTagNameNS(
            spreadsheetNamespace, 'cellXfs'
        )[0].children).filter((format) => format.localName === 'xf');
        cellFormats.forEach((format, styleId) => {
            if (!targetFillIds.has(Number(format.getAttribute('fillId') || 0))) return;
            format.setAttribute('fillId', '0');
            format.removeAttribute('applyFill');
            if (state.styleDefinitions[styleId]) {
                delete state.styleDefinitions[styleId].backgroundColor;
            }
        });
    }

    function getUnfilledStyleId(styleId) {
        const sourceId = Number(styleId) || 0;
        const sourceStyle = state.styleDefinitions[sourceId] || {};
        if (!sourceStyle.backgroundColor) return sourceId;
        if (Object.prototype.hasOwnProperty.call(state.unfilledStyleIds, sourceId)) {
            return state.unfilledStyleIds[sourceId];
        }
        const style = Object.assign({}, sourceStyle);
        delete style.backgroundColor;
        const unfilledId = state.styleDefinitions.push(style) - 1;
        state.unfilledStyleIds[sourceId] = unfilledId;
        state.unfilledStyleSources[unfilledId] = sourceId;
        return unfilledId;
    }

    function copyStyleWithoutFill(style) {
        if (!style) return null;
        const copy = Object.assign({}, style);
        delete copy.fill;
        return copy;
    }

    async function loadCellPresentation(zip, sheetPaths, sheetNames) {
        const stylesEntry = zip.file('xl/styles.xml');
        if (!stylesEntry) throw new Error('The workbook does not contain cell formatting data.');
        const stylesDocument = parseXml(await stylesEntry.async('string'), 'workbook styles');
        const themeEntry = zip.file('xl/theme/theme1.xml');
        const themeColors = themeEntry ? getThemeColors(parseXml(await themeEntry.async('string'), 'workbook theme')) : [];
        state.styleDefinitions = buildStyleDefinitions(stylesDocument, themeColors);
        removeAnnualBudgetSolidFills(stylesDocument);
        state.cellStyleIds = {};

        for (const sheetName of sheetNames) {
            const path = sheetPaths.get(sheetName);
            const sheetEntry = path && zip.file(path);
            if (!sheetEntry) throw new Error('Unable to load formatting for worksheet "' + sheetName + '".');
            const sheetDocument = parseXml(await sheetEntry.async('string'), 'worksheet formatting');
            const cellStyles = {};
            Array.from(sheetDocument.getElementsByTagNameNS(spreadsheetNamespace, 'c')).forEach((cell) => {
                if (cell.hasAttribute('s')) cellStyles[cell.getAttribute('r')] = Number(cell.getAttribute('s'));
            });
            state.cellStyleIds[sheetName] = cellStyles;
        }
    }

    function drawingMarker(anchor, markerName) {
        const marker = Array.from(anchor.children).find((child) =>
            child.namespaceURI === drawingNamespace && child.localName === markerName);
        if (!marker) return null;
        const value = (name) => {
            const element = Array.from(marker.children).find((child) => child.localName === name);
            return element ? Number(element.textContent) : 0;
        };
        return {
            col: value('col'),
            row: value('row'),
            colOffset: value('colOff'),
            rowOffset: value('rowOff')
        };
    }

    function imageMimeType(path) {
        const extension = path.split('.').pop().toLowerCase();
        const types = {
            png: 'image/png',
            jpg: 'image/jpeg',
            jpeg: 'image/jpeg',
            gif: 'image/gif',
            svg: 'image/svg+xml'
        };
        return types[extension] || '';
    }

    async function loadSheetImages(zip, sheetPath) {
        const pathParts = sheetPath.split('/');
        const sheetFile = pathParts.pop();
        const sheetDirectory = pathParts.join('/');
        const worksheetRelationshipsPath = sheetDirectory + '/_rels/' + sheetFile + '.rels';
        const worksheetRelationships = zip.file(worksheetRelationshipsPath);
        if (!worksheetRelationships) return [];

        const worksheetRelationshipsDocument = parseXml(
            await worksheetRelationships.async('string'),
            'worksheet drawing references'
        );
        const drawingRelationship = Array.from(worksheetRelationshipsDocument.getElementsByTagNameNS(
            packageRelationshipNamespace,
            'Relationship'
        )).find((relationship) => relationship.getAttribute('Type').endsWith('/drawing'));
        if (!drawingRelationship) return [];

        const drawingPath = resolveZipPath(sheetDirectory, drawingRelationship.getAttribute('Target'));
        const drawingEntry = zip.file(drawingPath);
        if (!drawingEntry) throw new Error('Unable to load drawings for worksheet "' + sheetFile + '".');
        const drawingDocument = parseXml(await drawingEntry.async('string'), 'worksheet drawings');
        const drawingDirectory = drawingPath.slice(0, drawingPath.lastIndexOf('/'));
        const drawingFile = drawingPath.slice(drawingPath.lastIndexOf('/') + 1);
        const drawingRelationships = zip.file(drawingDirectory + '/_rels/' + drawingFile + '.rels');
        if (!drawingRelationships) return [];

        const drawingRelationshipsDocument = parseXml(
            await drawingRelationships.async('string'),
            'drawing image references'
        );
        const imageTargets = new Map();
        Array.from(drawingRelationshipsDocument.getElementsByTagNameNS(
            packageRelationshipNamespace,
            'Relationship'
        )).forEach((relationship) => {
            imageTargets.set(relationship.getAttribute('Id'), relationship.getAttribute('Target'));
        });

        const anchors = [
            ...Array.from(drawingDocument.getElementsByTagNameNS(drawingNamespace, 'twoCellAnchor')),
            ...Array.from(drawingDocument.getElementsByTagNameNS(drawingNamespace, 'oneCellAnchor'))
        ];
        const images = [];
        for (const anchor of anchors) {
            const picture = Array.from(anchor.children).find((child) =>
                child.namespaceURI === drawingNamespace && child.localName === 'pic');
            if (!picture) continue;
            const blip = picture.getElementsByTagNameNS(drawingMainNamespace, 'blip')[0];
            const relationshipId = blip && blip.getAttributeNS(officeRelationshipNamespace, 'embed');
            const imageTarget = relationshipId && imageTargets.get(relationshipId);
            if (!imageTarget) continue;

            const imagePath = resolveZipPath(drawingDirectory, imageTarget);
            const mimeType = imageMimeType(imagePath);
            const imageEntry = mimeType && zip.file(imagePath);
            if (!imageEntry) continue;

            const from = drawingMarker(anchor, 'from');
            if (!from) continue;
            const to = drawingMarker(anchor, 'to');
            const extent = Array.from(anchor.children).find((child) =>
                child.namespaceURI === drawingNamespace && child.localName === 'ext');
            images.push({
                source: 'data:' + mimeType + ';base64,' + await imageEntry.async('base64'),
                from,
                to,
                width: extent ? Number(extent.getAttribute('cx')) : 0,
                height: extent ? Number(extent.getAttribute('cy')) : 0
            });
        }
        return images;
    }

    function showAlert(element, message, isError) {
        element.textContent = message;
        element.className = 'mt-3 rounded-lg border px-3 py-2 text-sm ' +
            (isError ? 'border-red-200 bg-red-50 text-red-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800');
    }

    function clearAlert(element) {
        if (!element) return;
        element.textContent = '';
        element.className = 'hidden';
    }

    function getCellValue(cell) {
        if (!cell || typeof cell.v === 'undefined' || cell.v === null) return '';
        return cell.w !== undefined ? String(cell.w) : String(cell.v);
    }

    function cellKey(sheetName, address) {
        return sheetName + ':' + address;
    }

    function getSheetLayout(sheetName) {
        if (!state.layoutChanges[sheetName]) {
            state.layoutChanges[sheetName] = {
                rows: [],
                columns: [],
                rowOperations: [],
                columnOperations: [],
                rowHeights: {},
                columnWidths: {}
            };
        }
        return state.layoutChanges[sheetName];
    }

    function shiftLayoutSizes(sizes, insertAt) {
        const shifted = {};
        Object.keys(sizes).forEach((index) => {
            const nextIndex = Number(index);
            shifted[nextIndex >= insertAt ? nextIndex + 1 : nextIndex] = sizes[index];
        });
        Object.keys(sizes).forEach((index) => delete sizes[index]);
        Object.assign(sizes, shifted);
    }

    function shiftCellAddress(address, axis, insertAt, count) {
        if (!/^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address)) return address;
        const cell = XLSX.utils.decode_cell(address);
        if (cell[axis] >= insertAt) cell[axis] += count;
        return XLSX.utils.encode_cell(cell);
    }

    function deleteCellAddress(address, axis, deleteAt) {
        if (!/^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address)) return address;
        const cell = XLSX.utils.decode_cell(address);
        if (cell[axis] > deleteAt) cell[axis]--;
        return XLSX.utils.encode_cell(cell);
    }

    function isExternalFormulaReference(source, offset, previous) {
        if (previous === ']') return true;
        if (previous !== ':') return false;
        return /\[[^\]]+\](?:'[^']+'|[A-Za-z_][A-Za-z0-9_.]*)!\$?[A-Z]{1,3}\$?[1-9][0-9]*:$/
            .test(source.slice(0, offset));
    }

    function shiftFormulaReferences(formula, targetSheet, axis, insertAt, formulaSheet) {
        const referencePattern = /"(?:[^"]|"")*"|(?:(?:'((?:[^']|'')+)'|([A-Za-z_][A-Za-z0-9_.]*))!)?(\$?)([A-Z]{1,3})(\$?)([1-9][0-9]*)/g;
        return formula.replace(referencePattern, (match, quotedSheet, unquotedSheet, columnAbsolute, columnName,
            rowAbsolute, rowNumber, offset, source) => {
            if (match.charAt(0) === '"') return match;
            const previous = source[offset - 1];
            const next = source[offset + match.length];
            if (isExternalFormulaReference(source, offset, previous) ||
                (previous && /[A-Za-z0-9_.]/.test(previous)) ||
                (next && /[A-Za-z0-9_.(]/.test(next))) return match;

            const referencedSheet = quotedSheet ? quotedSheet.replace(/''/g, "'") : unquotedSheet;
            if (referencedSheet
                ? referencedSheet.toLowerCase() !== targetSheet.toLowerCase()
                : String(formulaSheet || '').toLowerCase() !== targetSheet.toLowerCase()) return match;

            if (axis === 'r') {
                const row = Number(rowNumber);
                return row >= insertAt + 1
                    ? (quotedSheet ? "'" + quotedSheet + "'!" : unquotedSheet ? unquotedSheet + '!' : '') +
                        columnAbsolute + columnName + rowAbsolute + String(row + 1)
                    : match;
            }

            let column = 0;
            for (let index = 0; index < columnName.length; index++) {
                column = column * 26 + columnName.charCodeAt(index) - 64;
            }
            if (column < insertAt + 1) return match;
            const shiftedColumn = XLSX.utils.encode_col(column);
            return (quotedSheet ? "'" + quotedSheet + "'!" : unquotedSheet ? unquotedSheet + '!' : '') +
                columnAbsolute + shiftedColumn + rowAbsolute + rowNumber;
        });
    }

    function deleteFormulaReferences(formula, targetSheet, axis, deleteAt, formulaSheet) {
        const wholeRangePattern = /"(?:[^"]|"")*"|(?:(?:'((?:[^']|'')+)'|([A-Za-z_][A-Za-z0-9_.]*))!)?(\$?)([A-Z]{1,3})(\$?)([1-9][0-9]*):(?:(?:'((?:[^']|'')+)'|([A-Za-z_][A-Za-z0-9_.]*))!)?(\$?)([A-Z]{1,3})(\$?)([1-9][0-9]*)/g;
        formula = formula.replace(wholeRangePattern, (match, quotedStartSheet, unquotedStartSheet,
            columnAbsolute, startColumn, rowAbsolute, startRow, quotedEndSheet, unquotedEndSheet,
            endColumnAbsolute, endColumn, endRowAbsolute, endRow, offset, source) => {
            if (match.charAt(0) === '"') return match;
            const previous = source[offset - 1];
            const next = source[offset + match.length];
            if (isExternalFormulaReference(source, offset, previous) ||
                (previous && /[A-Za-z0-9_.]/.test(previous)) ||
                (next && /[A-Za-z0-9_.(]/.test(next))) return match;

            const startSheet = quotedStartSheet ? quotedStartSheet.replace(/''/g, "'") : unquotedStartSheet;
            const endSheet = quotedEndSheet
                ? quotedEndSheet.replace(/''/g, "'")
                : unquotedEndSheet || startSheet;
            const startOnTarget = startSheet
                ? startSheet.toLowerCase() === targetSheet.toLowerCase()
                : String(formulaSheet || '').toLowerCase() === targetSheet.toLowerCase();
            const endOnTarget = endSheet
                ? endSheet.toLowerCase() === targetSheet.toLowerCase()
                : String(formulaSheet || '').toLowerCase() === targetSheet.toLowerCase();
            if (!startOnTarget || !endOnTarget) return match;

            const getCoordinate = (columnName, rowNumber) => {
                if (axis === 'r') return Number(rowNumber) - 1;
                let column = 0;
                for (let index = 0; index < columnName.length; index++) {
                    column = column * 26 + columnName.charCodeAt(index) - 64;
                }
                return column - 1;
            };
            return getCoordinate(startColumn, startRow) === deleteAt &&
                getCoordinate(endColumn, endRow) === deleteAt ? '#REF!' : match;
        });

        const referencePattern = /"(?:[^"]|"")*"|(?:(?:'((?:[^']|'')+)'|([A-Za-z_][A-Za-z0-9_.]*))!)?(\$?)([A-Z]{1,3})(\$?)([1-9][0-9]*)/g;
        return formula.replace(referencePattern, (match, quotedSheet, unquotedSheet, columnAbsolute, columnName,
            rowAbsolute, rowNumber, offset, source) => {
            if (match.charAt(0) === '"') return match;
            const previous = source[offset - 1];
            const next = source[offset + match.length];
            if (isExternalFormulaReference(source, offset, previous) ||
                (previous && /[A-Za-z0-9_.]/.test(previous)) ||
                (next && /[A-Za-z0-9_.(]/.test(next))) return match;

            const referencedSheet = quotedSheet ? quotedSheet.replace(/''/g, "'") : unquotedSheet;
            if (referencedSheet
                ? referencedSheet.toLowerCase() !== targetSheet.toLowerCase()
                : String(formulaSheet || '').toLowerCase() !== targetSheet.toLowerCase()) return match;

            let coordinate = Number(rowNumber) - 1;
            if (axis === 'c') {
                coordinate = 0;
                for (let index = 0; index < columnName.length; index++) {
                    coordinate = coordinate * 26 + columnName.charCodeAt(index) - 64;
                }
                coordinate--;
            }
            const prefix = (quotedSheet ? "'" + quotedSheet + "'!" :
                unquotedSheet ? unquotedSheet + '!' : '');
            if (coordinate < deleteAt) return match;
            if (coordinate > deleteAt) {
                coordinate--;
            } else if (next === ':') {
                return match;
            } else if (previous !== ':') {
                return '#REF!';
            } else {
                coordinate--;
            }

            const shiftedColumn = axis === 'c'
                ? XLSX.utils.encode_col(coordinate)
                : columnName;
            const shiftedRow = axis === 'r' ? String(coordinate + 1) : rowNumber;
            return prefix + columnAbsolute + shiftedColumn + rowAbsolute + shiftedRow;
        });
    }

    function shiftDeletedObjectKeys(object, sheetName, axis, deleteAt) {
        const prefix = sheetName + ':';
        Object.keys(object).forEach((key) => {
            if (!key.startsWith(prefix)) return;
            const address = key.slice(prefix.length);
            if (!/^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address)) return;
            const cell = XLSX.utils.decode_cell(address);
            if (cell[axis] === deleteAt) {
                delete object[key];
                return;
            }
            const shiftedAddress = deleteCellAddress(address, axis, deleteAt);
            if (shiftedAddress === address) return;
            const value = object[key];
            delete object[key];
            object[cellKey(sheetName, shiftedAddress)] = value;
        });
    }

    function shiftDeletedStyleKeys(styleMap, axis, deleteAt) {
        Object.keys(styleMap).forEach((address) => {
            const cell = XLSX.utils.decode_cell(address);
            if (cell[axis] === deleteAt) {
                delete styleMap[address];
                return;
            }
            const shiftedAddress = deleteCellAddress(address, axis, deleteAt);
            if (shiftedAddress === address) return;
            const styleId = styleMap[address];
            delete styleMap[address];
            styleMap[shiftedAddress] = styleId;
        });
    }

    function shiftDeletedFormulaCacheKeys(sheetName, axis, deleteAt) {
        const prefix = sheetName + ':';
        state.formulaCacheClears = new Set(Array.from(state.formulaCacheClears).flatMap((key) => {
            if (!key.startsWith(prefix)) return [key];
            const address = key.slice(prefix.length);
            if (!/^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address)) return [key];
            if (XLSX.utils.decode_cell(address)[axis] === deleteAt) return [];
            return [cellKey(sheetName, deleteCellAddress(address, axis, deleteAt))];
        }));
    }

    function shiftFormulaCells(targetSheet, axis, insertAt) {
        state.workbook.SheetNames.forEach((sheetName) => {
            const sheet = state.workbook.Sheets[sheetName];
            Object.keys(sheet).forEach((address) => {
                const cell = sheet[address];
                if (cell && cell.f) {
                    cell.f = shiftFormulaReferences(cell.f, targetSheet, axis, insertAt, sheetName);
                }
            });
        });
    }

    function shiftObjectCellKeys(object, sheetName, axis, insertAt) {
        const prefix = sheetName + ':';
        Object.keys(object)
            .filter((key) => key.startsWith(prefix))
            .sort((left, right) =>
                XLSX.utils.decode_cell(right.slice(prefix.length))[axis] -
                XLSX.utils.decode_cell(left.slice(prefix.length))[axis]
            )
            .forEach((key) => {
                const address = key.slice(prefix.length);
                const shiftedAddress = shiftCellAddress(address, axis, insertAt, 1);
                if (shiftedAddress === address) return;
                const value = object[key];
                delete object[key];
                object[cellKey(sheetName, shiftedAddress)] = value;
            });
    }

    function shiftStyleCellKeys(styleMap, axis, insertAt) {
        Object.keys(styleMap).sort((left, right) =>
            XLSX.utils.decode_cell(right)[axis] - XLSX.utils.decode_cell(left)[axis]
        ).forEach((address) => {
            const shiftedAddress = shiftCellAddress(address, axis, insertAt, 1);
            if (shiftedAddress === address) return;
            const styleId = styleMap[address];
            delete styleMap[address];
            styleMap[shiftedAddress] = styleId;
        });
    }

    function shiftFormulaCacheKeys(sheetName, axis, insertAt) {
        const prefix = sheetName + ':';
        state.formulaCacheClears = new Set(Array.from(state.formulaCacheClears).map((key) => {
            if (!key.startsWith(prefix)) return key;
            const address = key.slice(prefix.length);
            return cellKey(sheetName, shiftCellAddress(address, axis, insertAt, 1));
        }));
    }

    function shiftSheetMerges(sheet, axis, insertAt) {
        (sheet['!merges'] || []).forEach((merge) => {
            if (merge.s[axis] >= insertAt) {
                merge.s[axis]++;
                merge.e[axis]++;
            } else if (merge.e[axis] >= insertAt) {
                merge.e[axis]++;
            }
        });
    }

    function shiftSheetImages(sheetName, axis, insertAt) {
        (state.imagesBySheet[sheetName] || []).forEach((image) => {
            if (image.from[axis] >= insertAt) image.from[axis]++;
            if (image.to && image.to[axis] >= insertAt) image.to[axis]++;
        });
    }

    function moveSheetCells(sheet, axis, insertAt) {
        const cells = Object.keys(sheet).filter((address) => /^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address));
        const moved = [];
        cells.forEach((address) => {
            const shiftedAddress = shiftCellAddress(address, axis, insertAt, 1);
            if (shiftedAddress !== address) {
                moved.push([address, shiftedAddress, sheet[address]]);
                delete sheet[address];
            }
        });
        moved.forEach((entry) => {
            sheet[entry[1]] = entry[2];
        });
    }

    function findStyledTemplateRow(sheetName, range, insertAt, preferredRow) {
        const styleMap = state.cellStyleIds[sheetName] || {};
        let bestRow = preferredRow;
        let bestDistance = Infinity;
        let bestScore = 0;
        const radius = 6;

        for (let row = range.s.r; row <= range.e.r; row++) {
            const distance = row < insertAt ? insertAt - 1 - row : row - insertAt + 1;
            if (distance > radius) continue;
            let score = 0;
            for (let col = range.s.c; col <= range.e.c; col++) {
                const address = XLSX.utils.encode_cell({ r: row, c: col });
                const styleId = styleMap[address] || 0;
                const style = state.styleDefinitions[styleId] || {};
                if (style.borderTop || style.borderBottom) score++;
            }
            if (score > 0 && (distance < bestDistance || (distance === bestDistance && score > bestScore))) {
                bestRow = row;
                bestDistance = distance;
                bestScore = score;
            }
        }
        return bestRow;
    }

    function getRowBorderColumns(sheetName, row, startColumn, endColumn) {
        const styleMap = state.cellStyleIds[sheetName] || {};
        const columns = [];
        for (let column = startColumn; column <= endColumn; column++) {
            const address = XLSX.utils.encode_cell({ r: row, c: column });
            const styleId = styleMap[address] || 0;
            const style = state.styleDefinitions[styleId] || {};
            if (style.borderTop || style.borderBottom) columns.push(column);
        }
        return columns;
    }

    function findTableRowRegion(sheetName, range, insertAt) {
        const preferredRow = Math.max(range.s.r, Math.min(range.e.r, insertAt - 1));
        const templateIndex = findStyledTemplateRow(sheetName, range, insertAt, preferredRow);
        const columns = getRowBorderColumns(sheetName, templateIndex, range.s.c, range.e.c);
        if (columns.length === 0) return null;
        const startColumn = columns[0];
        const endColumn = columns[columns.length - 1];
        const hasTableBorders = (row) =>
            getRowBorderColumns(sheetName, row, startColumn, endColumn).length > 0;

        let startRow = templateIndex;
        let endRow = templateIndex;
        while (startRow > range.s.r && hasTableBorders(startRow - 1)) startRow--;
        while (endRow < range.e.r && hasTableBorders(endRow + 1)) endRow++;
        if (insertAt < startRow || insertAt > endRow + 1) return null;
        return { tableStartRow: startRow, tableEndRow: endRow, startColumn, endColumn, templateIndex };
    }

    function shiftTableCellKeys(object, sheetName, insertAt, tableEndRow, startColumn, endColumn) {
        const prefix = sheetName + ':';
        Object.keys(object).forEach((key) => {
            if (!key.startsWith(prefix)) return;
            const address = key.slice(prefix.length);
            if (!/^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address)) return;
            const cell = XLSX.utils.decode_cell(address);
            if (cell.r < insertAt || cell.r > tableEndRow ||
                cell.c < startColumn || cell.c > endColumn) return;
            const value = object[key];
            delete object[key];
            cell.r++;
            object[cellKey(sheetName, XLSX.utils.encode_cell(cell))] = value;
        });
    }

    function shiftTableStyleKeys(styleMap, insertAt, tableEndRow, startColumn, endColumn) {
        Object.keys(styleMap).forEach((address) => {
            const cell = XLSX.utils.decode_cell(address);
            if (cell.r < insertAt || cell.r > tableEndRow ||
                cell.c < startColumn || cell.c > endColumn) return;
            const styleId = styleMap[address];
            delete styleMap[address];
            cell.r++;
            styleMap[XLSX.utils.encode_cell(cell)] = styleId;
        });
    }

    function shiftTableFormulaCacheKeys(sheetName, insertAt, tableEndRow, startColumn, endColumn) {
        const prefix = sheetName + ':';
        state.formulaCacheClears = new Set(Array.from(state.formulaCacheClears).map((key) => {
            if (!key.startsWith(prefix)) return key;
            const address = key.slice(prefix.length);
            if (!/^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address)) return key;
            const cell = XLSX.utils.decode_cell(address);
            if (cell.r < insertAt || cell.r > tableEndRow ||
                cell.c < startColumn || cell.c > endColumn) return key;
            cell.r++;
            return cellKey(sheetName, XLSX.utils.encode_cell(cell));
        }));
    }

    function shiftTableFormulaReferences(formula, targetSheet, insertAt, tableEndRow,
        startColumn, endColumn, formulaSheet) {
        const referencePattern = /"(?:[^"]|"")*"|(?:(?:'((?:[^']|'')+)'|([A-Za-z_][A-Za-z0-9_.]*))!)?(\$?)([A-Z]{1,3})(\$?)([1-9][0-9]*)/g;
        return formula.replace(referencePattern, (match, quotedSheet, unquotedSheet, columnAbsolute,
            columnName, rowAbsolute, rowNumber, offset, source) => {
            if (match.charAt(0) === '"') return match;
            const previous = source[offset - 1];
            const next = source[offset + match.length];
            if (isExternalFormulaReference(source, offset, previous) ||
                (previous && /[A-Za-z0-9_.]/.test(previous)) ||
                (next && /[A-Za-z0-9_.(]/.test(next))) return match;
            const referencedSheet = quotedSheet ? quotedSheet.replace(/''/g, "'") : unquotedSheet;
            if (referencedSheet
                ? referencedSheet.toLowerCase() !== targetSheet.toLowerCase()
                : String(formulaSheet || '').toLowerCase() !== targetSheet.toLowerCase()) return match;

            let column = 0;
            for (let index = 0; index < columnName.length; index++) {
                column = column * 26 + columnName.charCodeAt(index) - 64;
            }
            const row = Number(rowNumber) - 1;
            if (column - 1 < startColumn || column - 1 > endColumn ||
                row < insertAt || row > tableEndRow) return match;
            const prefix = quotedSheet ? "'" + quotedSheet + "'!" :
                unquotedSheet ? unquotedSheet + '!' : '';
            return prefix + columnAbsolute + columnName + rowAbsolute + String(row + 2);
        });
    }

    function ensureTableInsertionSpace(sheetName, sheet, row, startColumn, endColumn) {
        const styleMap = state.cellStyleIds[sheetName] || {};
        for (let column = startColumn; column <= endColumn; column++) {
            const address = XLSX.utils.encode_cell({ r: row, c: column });
            const cell = sheet[address];
            const key = cellKey(sheetName, address);
            const originalValue = state.originalValues[key];
            if ((cell && (cell.f || getCellValue(cell) !== '')) ||
                (typeof originalValue !== 'undefined' && originalValue !== '') ||
                (Object.prototype.hasOwnProperty.call(state.edits, key) && state.edits[key] !== '') ||
                Number(styleMap[address]) > 0 || (cell && Number(cell.s) > 0)) {
                throw new Error('There is already content or formatting below this table, so a table row cannot be added there.');
            }
        }
        const hasOverlappingMerge = (sheet['!merges'] || []).some((merge) =>
            merge.s.r <= row && merge.e.r >= row &&
            merge.s.c <= endColumn && merge.e.c >= startColumn);
        if (hasOverlappingMerge) {
            throw new Error('There is a merged area below this table, so a table row cannot be added there.');
        }
    }

    function insertTableRow(sheetName, operation, recordChange) {
        const sheet = state.workbook.Sheets[sheetName];
        if (!sheet) throw new Error('The selected worksheet is unavailable.');
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        const insertAt = Number(operation.index);
        const tableStartRow = Number(operation.tableStartRow);
        const tableEndRow = Number(operation.tableEndRow);
        const startColumn = Number(operation.startColumn);
        const endColumn = Number(operation.endColumn);
        const templateRow = Number(operation.templateIndex);
        if (![insertAt, tableStartRow, tableEndRow, startColumn, endColumn, templateRow]
            .every(Number.isInteger) ||
            insertAt < tableStartRow || insertAt > tableEndRow + 1 ||
            tableEndRow > range.e.r || startColumn < range.s.c || endColumn > range.e.c ||
            startColumn > endColumn || tableStartRow < range.s.r || tableStartRow > tableEndRow ||
            templateRow < tableStartRow || templateRow > tableEndRow) {
            throw new Error('Select a row inside a formatted table before adding a table row.');
        }
        ensureTableInsertionSpace(sheetName, sheet, tableEndRow + 1, startColumn, endColumn);

        const templateRowInfo = sheet['!rows'] && sheet['!rows'][templateRow];
        const templateCells = [];
        const templateStyles = {};
        for (let column = startColumn; column <= endColumn; column++) {
            const address = XLSX.utils.encode_cell({ r: templateRow, c: column });
            templateCells.push([column, sheet[address] && sheet[address].s
                ? copyStyleWithoutFill(sheet[address].s)
                : null]);
            templateStyles[column] = state.cellStyleIds[sheetName] &&
                state.cellStyleIds[sheetName][address] || 0;
        }

        state.workbook.SheetNames.forEach((formulaSheet) => {
            const formulaWorksheet = state.workbook.Sheets[formulaSheet];
            Object.keys(formulaWorksheet).forEach((address) => {
                const cell = formulaWorksheet[address];
                if (!cell || !cell.f) return;
                const formula = shiftTableFormulaReferences(cell.f, sheetName, insertAt, tableEndRow,
                    startColumn, endColumn, formulaSheet);
                if (formula !== cell.f) {
                    cell.f = formula;
                    delete cell.v;
                    delete cell.w;
                    state.formulaCacheClears.add(cellKey(formulaSheet, address));
                }
            });
        });

        const movedCells = [];
        Object.keys(sheet).forEach((address) => {
            if (!/^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address)) return;
            const cell = XLSX.utils.decode_cell(address);
            if (cell.r < insertAt || cell.r > tableEndRow ||
                cell.c < startColumn || cell.c > endColumn) return;
            movedCells.push([address, cell, sheet[address]]);
            delete sheet[address];
        });
        movedCells.forEach(([, cell, value]) => {
            cell.r++;
            sheet[XLSX.utils.encode_cell(cell)] = value;
        });

        const styleMap = state.cellStyleIds[sheetName] || (state.cellStyleIds[sheetName] = {});
        shiftTableStyleKeys(styleMap, insertAt, tableEndRow, startColumn, endColumn);
        shiftTableCellKeys(state.originalValues, sheetName, insertAt, tableEndRow, startColumn, endColumn);
        shiftTableCellKeys(state.edits, sheetName, insertAt, tableEndRow, startColumn, endColumn);
        shiftTableFormulaCacheKeys(sheetName, insertAt, tableEndRow, startColumn, endColumn);

        (sheet['!merges'] || []).forEach((merge) => {
            if (merge.s.c < startColumn || merge.e.c > endColumn) return;
            if (merge.s.r >= insertAt && merge.s.r <= tableEndRow) {
                merge.s.r++;
                merge.e.r++;
            } else if (merge.s.r < insertAt && merge.e.r >= insertAt) {
                merge.e.r++;
            }
        });

        const oldRows = sheet['!rows'] || [];
        const nextRows = oldRows.slice();
        for (let row = tableEndRow; row >= insertAt; row--) {
            nextRows[row + 1] = oldRows[row];
        }
        nextRows[insertAt] = templateRowInfo ? Object.assign({}, templateRowInfo) : {};
        sheet['!rows'] = nextRows;
        range.e.r = Math.max(range.e.r, tableEndRow + 1);
        sheet['!ref'] = XLSX.utils.encode_range(range);
        const layout = getSheetLayout(sheetName);
        const templateHeight = layout.rowHeights[String(templateRow)];
        const shiftedHeights = {};
        Object.keys(layout.rowHeights).forEach((row) => {
            const index = Number(row);
            shiftedHeights[index >= insertAt && index <= tableEndRow ? index + 1 : index] =
                layout.rowHeights[row];
        });
        Object.keys(layout.rowHeights).forEach((row) => delete layout.rowHeights[row]);
        Object.assign(layout.rowHeights, shiftedHeights);
        if (typeof templateHeight === 'number') layout.rowHeights[String(insertAt)] = templateHeight;
        templateCells.forEach(([column, style]) => {
            const address = XLSX.utils.encode_cell({ r: insertAt, c: column });
            const cell = { t: 's', v: '' };
            if (style) cell.s = style;
            sheet[address] = cell;
            styleMap[address] = getUnfilledStyleId(templateStyles[column]);
            state.originalValues[cellKey(sheetName, address)] = '';
        });
        (state.imagesBySheet[sheetName] || []).forEach((image) => {
            const inTableColumns = image.from.col >= startColumn && image.from.col <= endColumn;
            if (inTableColumns && image.from.row >= insertAt && image.from.row <= tableEndRow) {
                image.from.row++;
            }
            if (image.to && image.to.col >= startColumn && image.to.col <= endColumn &&
                image.to.row >= insertAt && image.to.row <= tableEndRow) {
                image.to.row++;
            }
        });
        if (recordChange) {
            layout.rowOperations.push({
                type: 'insertTable',
                index: insertAt,
                tableStartRow: Number(operation.tableStartRow),
                tableEndRow,
                startColumn,
                endColumn,
                templateIndex: templateRow
            });
        }
    }

    function insertSelectedTableRow(sheetName, insertAt) {
        const sheet = state.workbook.Sheets[sheetName];
        if (!sheet) throw new Error('The selected worksheet is unavailable.');
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        const region = findTableRowRegion(sheetName, range, insertAt);
        if (!region) {
            throw new Error('Select a cell inside the formatted table before adding a table row.');
        }
        insertTableRow(sheetName, Object.assign({ index: insertAt }, region), true);
    }

    function insertSheetRow(sheetName, insertAt, recordChange, requestedTemplateRow) {
        const sheet = state.workbook.Sheets[sheetName];
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        if (!sheet || insertAt < range.s.r || insertAt > range.e.r + 1) {
            throw new Error('Select a row inside the worksheet before adding a row.');
        }
        const preferredRow = Math.max(range.s.r, Math.min(range.e.r, insertAt - 1));
        const templateRow = Number.isInteger(requestedTemplateRow) &&
            requestedTemplateRow >= range.s.r && requestedTemplateRow <= range.e.r
            ? requestedTemplateRow
            : findStyledTemplateRow(sheetName, range, insertAt, preferredRow);
        const templateRowInfo = sheet['!rows'] && sheet['!rows'][templateRow];
        const templateMerges = (sheet['!merges'] || [])
            .filter((merge) => merge.s.r === templateRow && merge.e.r === templateRow)
            .map((merge) => ({
                startColumn: merge.s.c,
                endColumn: merge.e.c
            }));
        const templateCells = [];
        const templateStyles = {};
        for (let col = range.s.c; col <= range.e.c; col++) {
            const address = XLSX.utils.encode_cell({ r: templateRow, c: col });
            templateCells.push([col, sheet[address] && sheet[address].s
                ? copyStyleWithoutFill(sheet[address].s)
                : null]);
            templateStyles[col] = state.cellStyleIds[sheetName] && state.cellStyleIds[sheetName][address] || 0;
        }

        shiftFormulaCells(sheetName, 'r', insertAt);
        moveSheetCells(sheet, 'r', insertAt);
        shiftStyleCellKeys(state.cellStyleIds[sheetName] || {}, 'r', insertAt);
        shiftObjectCellKeys(state.originalValues, sheetName, 'r', insertAt);
        shiftObjectCellKeys(state.edits, sheetName, 'r', insertAt);
        shiftFormulaCacheKeys(sheetName, 'r', insertAt);
        shiftSheetMerges(sheet, 'r', insertAt);
        templateMerges.forEach((merge) => {
            sheet['!merges'].push({
                s: { r: insertAt, c: merge.startColumn },
                e: { r: insertAt, c: merge.endColumn }
            });
        });
        shiftSheetImages(sheetName, 'row', insertAt);

        const oldRows = sheet['!rows'] || [];
        const nextRows = [];
        oldRows.forEach((rowInfo, rowIndex) => {
            nextRows[rowIndex < insertAt ? rowIndex : rowIndex + 1] = rowInfo;
        });
        nextRows[insertAt] = templateRowInfo ? Object.assign({}, templateRowInfo) : {};
        sheet['!rows'] = nextRows;

        range.e.r++;
        sheet['!ref'] = XLSX.utils.encode_range(range);
        const styleMap = state.cellStyleIds[sheetName] || (state.cellStyleIds[sheetName] = {});
        templateCells.forEach(([col, style]) => {
            const address = XLSX.utils.encode_cell({ r: insertAt, c: col });
            const cell = { t: 's', v: '' };
            if (style) cell.s = style;
            sheet[address] = cell;
            styleMap[address] = getUnfilledStyleId(templateStyles[col]);
            state.originalValues[cellKey(sheetName, address)] = '';
        });

        const layout = getSheetLayout(sheetName);
        shiftLayoutSizes(layout.rowHeights, insertAt);
        if (recordChange) {
            layout.rowOperations.push({
                type: 'insert',
                index: insertAt,
                templateIndex: templateRow
            });
        }
        return insertAt;
    }

    function insertSheetSpacerRow(sheetName, insertAt, recordChange, requestedTemplateRow) {
        insertSheetRow(sheetName, insertAt, recordChange, requestedTemplateRow);
        const sheet = state.workbook.Sheets[sheetName];
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        const styleMap = state.cellStyleIds[sheetName] || {};
        for (let col = range.s.c; col <= range.e.c; col++) {
            const address = XLSX.utils.encode_cell({ r: insertAt, c: col });
            delete sheet[address];
            delete styleMap[address];
            delete state.originalValues[cellKey(sheetName, address)];
            delete state.edits[cellKey(sheetName, address)];
        }
        sheet['!rows'][insertAt] = {};
        sheet['!merges'] = (sheet['!merges'] || []).filter((merge) =>
            merge.s.r !== insertAt || merge.e.r !== insertAt);
        const layout = getSheetLayout(sheetName);
        delete layout.rowHeights[String(insertAt)];
        if (recordChange) layout.rowOperations[layout.rowOperations.length - 1].spacer = true;
        return insertAt;
    }

    function insertSheetColumn(sheetName, insertAt, recordChange) {
        const sheet = state.workbook.Sheets[sheetName];
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        if (!sheet || insertAt < range.s.c || insertAt > range.e.c + 1) {
            throw new Error('Select a column inside the worksheet before adding a column.');
        }
        const templateColumn = Math.max(range.s.c, Math.min(range.e.c, insertAt - 1));
        const templateCells = [];
        const templateStyles = {};
        for (let row = range.s.r; row <= range.e.r; row++) {
            const address = XLSX.utils.encode_cell({ r: row, c: templateColumn });
            templateCells.push([row, sheet[address] && sheet[address].s
                ? copyStyleWithoutFill(sheet[address].s)
                : null]);
            templateStyles[row] = state.cellStyleIds[sheetName] && state.cellStyleIds[sheetName][address] || 0;
        }

        shiftFormulaCells(sheetName, 'c', insertAt);
        moveSheetCells(sheet, 'c', insertAt);
        shiftStyleCellKeys(state.cellStyleIds[sheetName] || {}, 'c', insertAt);
        shiftObjectCellKeys(state.originalValues, sheetName, 'c', insertAt);
        shiftObjectCellKeys(state.edits, sheetName, 'c', insertAt);
        shiftFormulaCacheKeys(sheetName, 'c', insertAt);
        shiftSheetMerges(sheet, 'c', insertAt);
        shiftSheetImages(sheetName, 'col', insertAt);

        const oldColumns = sheet['!cols'] || [];
        const nextColumns = [];
        oldColumns.forEach((columnInfo, columnIndex) => {
            nextColumns[columnIndex < insertAt ? columnIndex : columnIndex + 1] = columnInfo;
        });
        nextColumns[insertAt] = oldColumns[templateColumn] ? Object.assign({}, oldColumns[templateColumn]) : {};
        sheet['!cols'] = nextColumns;

        range.e.c++;
        sheet['!ref'] = XLSX.utils.encode_range(range);
        const styleMap = state.cellStyleIds[sheetName] || (state.cellStyleIds[sheetName] = {});
        templateCells.forEach(([row, style]) => {
            const address = XLSX.utils.encode_cell({ r: row, c: insertAt });
            const cell = { t: 's', v: '' };
            if (style) cell.s = style;
            sheet[address] = cell;
            styleMap[address] = getUnfilledStyleId(templateStyles[row]);
            state.originalValues[cellKey(sheetName, address)] = '';
        });

        const layout = getSheetLayout(sheetName);
        shiftLayoutSizes(layout.columnWidths, insertAt);
        if (recordChange) layout.columnOperations.push({ type: 'insert', index: insertAt });
        return insertAt;
    }

    function deleteLayoutSizes(sizes, deleteAt) {
        const shifted = {};
        Object.keys(sizes).forEach((index) => {
            const currentIndex = Number(index);
            if (currentIndex === deleteAt) return;
            shifted[currentIndex > deleteAt ? currentIndex - 1 : currentIndex] = sizes[index];
        });
        Object.keys(sizes).forEach((index) => delete sizes[index]);
        Object.assign(sizes, shifted);
    }

    function deleteSheetMerges(sheet, axis, deleteAt) {
        sheet['!merges'] = (sheet['!merges'] || []).filter((merge) => {
            if (merge.s[axis] > deleteAt) {
                merge.s[axis]--;
                merge.e[axis]--;
                return true;
            }
            if (merge.e[axis] < deleteAt) return true;
            if (merge.s[axis] === deleteAt && merge.e[axis] === deleteAt) return false;
            if (merge.e[axis] >= deleteAt) merge.e[axis]--;
            return merge.e[axis] >= merge.s[axis] &&
                (merge.s.r !== merge.e.r || merge.s.c !== merge.e.c);
        });
    }

    function deleteSheetImages(sheetName, markerAxis, deleteAt) {
        state.imagesBySheet[sheetName] = (state.imagesBySheet[sheetName] || []).filter((image) => {
            if (image.from[markerAxis] === deleteAt) return false;
            if (image.from[markerAxis] > deleteAt) image.from[markerAxis]--;
            if (image.to && image.to[markerAxis] > deleteAt) image.to[markerAxis]--;
            return true;
        });
    }

    function deleteSheetCells(sheet, axis, deleteAt) {
        const cells = Object.keys(sheet).filter((address) => /^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address));
        const moved = [];
        cells.forEach((address) => {
            const cell = XLSX.utils.decode_cell(address);
            if (cell[axis] === deleteAt) {
                delete sheet[address];
                return;
            }
            const shiftedAddress = deleteCellAddress(address, axis, deleteAt);
            if (shiftedAddress !== address) {
                moved.push([address, shiftedAddress, sheet[address]]);
                delete sheet[address];
            }
        });
        moved.forEach(([oldAddress, newAddress, cell]) => {
            delete sheet[oldAddress];
            sheet[newAddress] = cell;
        });
    }

    function deleteFormulaReferencesInWorkbook(sheetName, axis, deleteAt) {
        state.workbook.SheetNames.forEach((formulaSheet) => {
            const sheet = state.workbook.Sheets[formulaSheet];
            Object.keys(sheet).forEach((address) => {
                const cell = sheet[address];
                if (cell && cell.f) {
                    const formula = deleteFormulaReferences(cell.f, sheetName, axis, deleteAt, formulaSheet);
                    if (formula !== cell.f) {
                        cell.f = formula;
                        delete cell.v;
                        delete cell.w;
                        state.formulaCacheClears.add(cellKey(formulaSheet, address));
                    }
                }
            });
        });
    }

    function deleteSheetRow(sheetName, deleteAt, recordChange) {
        const sheet = state.workbook.Sheets[sheetName];
        if (!sheet) throw new Error('The selected worksheet is unavailable.');
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        if (deleteAt < range.s.r || deleteAt > range.e.r || range.e.r <= range.s.r) {
            throw new Error('The last worksheet row cannot be deleted.');
        }

        deleteFormulaReferencesInWorkbook(sheetName, 'r', deleteAt);
        deleteSheetCells(sheet, 'r', deleteAt);
        deleteSheetMerges(sheet, 'r', deleteAt);
        shiftDeletedStyleKeys(state.cellStyleIds[sheetName] || {}, 'r', deleteAt);
        shiftDeletedObjectKeys(state.originalValues, sheetName, 'r', deleteAt);
        shiftDeletedObjectKeys(state.edits, sheetName, 'r', deleteAt);
        shiftDeletedFormulaCacheKeys(sheetName, 'r', deleteAt);

        const nextRows = [];
        (sheet['!rows'] || []).forEach((rowInfo, rowIndex) => {
            if (rowIndex < deleteAt) nextRows[rowIndex] = rowInfo;
            else if (rowIndex > deleteAt) nextRows[rowIndex - 1] = rowInfo;
        });
        sheet['!rows'] = nextRows;
        range.e.r--;
        sheet['!ref'] = XLSX.utils.encode_range(range);
        deleteSheetImages(sheetName, 'row', deleteAt);
        deleteLayoutSizes(getSheetLayout(sheetName).rowHeights, deleteAt);
        if (recordChange) getSheetLayout(sheetName).rowOperations.push({ type: 'delete', index: deleteAt });
    }

    function deleteSheetColumn(sheetName, deleteAt, recordChange) {
        const sheet = state.workbook.Sheets[sheetName];
        if (!sheet) throw new Error('The selected worksheet is unavailable.');
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        if (deleteAt < range.s.c || deleteAt > range.e.c || range.e.c <= range.s.c) {
            throw new Error('The last worksheet column cannot be deleted.');
        }

        deleteFormulaReferencesInWorkbook(sheetName, 'c', deleteAt);
        deleteSheetCells(sheet, 'c', deleteAt);
        deleteSheetMerges(sheet, 'c', deleteAt);
        shiftDeletedStyleKeys(state.cellStyleIds[sheetName] || {}, 'c', deleteAt);
        shiftDeletedObjectKeys(state.originalValues, sheetName, 'c', deleteAt);
        shiftDeletedObjectKeys(state.edits, sheetName, 'c', deleteAt);
        shiftDeletedFormulaCacheKeys(sheetName, 'c', deleteAt);

        const nextColumns = [];
        (sheet['!cols'] || []).forEach((columnInfo, columnIndex) => {
            if (columnIndex < deleteAt) nextColumns[columnIndex] = columnInfo;
            else if (columnIndex > deleteAt) nextColumns[columnIndex - 1] = columnInfo;
        });
        sheet['!cols'] = nextColumns;
        range.e.c--;
        sheet['!ref'] = XLSX.utils.encode_range(range);
        deleteSheetImages(sheetName, 'col', deleteAt);
        deleteLayoutSizes(getSheetLayout(sheetName).columnWidths, deleteAt);
        if (recordChange) getSheetLayout(sheetName).columnOperations.push({ type: 'delete', index: deleteAt });
    }

    function setCellValue(sheet, address, value) {
        let cell = sheet[address];
        if (!cell) {
            cell = {};
            sheet[address] = cell;
        }
        delete cell.f;
        delete cell.w;
        delete cell.h;
        if (value === '') {
            delete cell.v;
            cell.t = 's';
            return;
        }
        cell.v = value;
        cell.t = 's';
        cell.w = value;
    }

    function addOverride(sheetName, address, value) {
        const key = cellKey(sheetName, address);
        state.edits[key] = value;
        setCellValue(state.workbook.Sheets[sheetName], address, value);
    }

    function clearSelectedCell() {
        if (!state.workbook || !state.selectedCell) return;
        collectCurrentCells();
        const address = XLSX.utils.encode_cell(state.selectedCell);
        const cell = state.workbook.Sheets[state.currentSheet][address];
        if (cell && cell.f) {
            showAlert(editorAlert, 'Formula cells cannot be cleared.', true);
            return;
        }
        addOverride(state.currentSheet, address, '');
        renderSheet();
        showAlert(editorAlert, 'Selected cell cleared. Save the draft to keep this change.', false);
    }

    function clearSampleCell(sheetName, sheet, address) {
        const cell = sheet[address];
        if (!cell || cell.f || getCellValue(cell) === '') return;
        addOverride(sheetName, address, '');
    }

    function readRows(sheet) {
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        const rows = [];
        for (let row = range.s.r; row <= range.e.r; row++) {
            const values = [];
            for (let col = range.s.c; col <= range.e.c; col++) {
                const address = XLSX.utils.encode_cell({ r: row, c: col });
                values.push(getCellValue(sheet[address]));
            }
            rows.push(values.join(' ').toUpperCase());
        }
        return rows;
    }

    function findLabelCell(sheet, row, label) {
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        for (let col = range.s.c; col <= range.e.c; col++) {
            const address = XLSX.utils.encode_cell({ r: row, c: col });
            if (getCellValue(sheet[address]).toUpperCase().includes(label)) return col;
        }
        return -1;
    }

    function clearSignatoryNames(sheetName, sheet, rows) {
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        for (let row = 0; row < rows.length; row++) {
            if (!/(PREPARED\s*(BY)?|ATTESTED|NOTED)\s*:?/.test(rows[row])) continue;
            for (let candidateRow = row + 1; candidateRow <= Math.min(row + 3, range.e.r); candidateRow++) {
                for (let col = range.s.c; col <= range.e.c; col++) {
                    const address = XLSX.utils.encode_cell({ r: candidateRow, c: col });
                    const value = getCellValue(sheet[address]).trim();
                    if (/^[A-Z .'-]{8,}$/i.test(value) &&
                        value.split(/\s+/).filter(Boolean).length >= 2 &&
                        !/\b(SK|CHAIRPERSON|TREASURER|SECRETARY|LYDO)\b/i.test(value)) {
                        addOverride(sheetName, address, '');
                    }
                }
            }
        }
    }

    function sanitizeWorkbook() {
        const year = Number(config.workbookYear);
        const barangay = String(config.barangay || '').replace(/^Barangay\s+/i, '').trim();

        state.workbook.SheetNames.forEach((sheetName) => {
            const sheet = state.workbook.Sheets[sheetName];
            const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
            const rows = readRows(sheet);
            const lowerName = sheetName.toLowerCase();

            for (let row = range.s.r; row <= range.e.r; row++) {
                for (let col = range.s.c; col <= range.e.c; col++) {
                    const address = XLSX.utils.encode_cell({ r: row, c: col });
                    const cell = sheet[address];
                    if (!cell || cell.f) continue;
                    const value = getCellValue(cell);
                    if (!value) continue;

                    let updatedValue = value;
                    if (/^BARANGAY\b/i.test(updatedValue.trim())) {
                        updatedValue = 'BARANGAY ' + barangay;
                    } else {
                        updatedValue = updatedValue.replace(/\bCY\s+(\d{4})\s*-\s*(\d{4})\b/gi, 'CY ' + year + '-' + (year + 2));
                        updatedValue = updatedValue.replace(/\b(?:19|20)\d{2}\b/g, (match, offset, source) => {
                            const prefix = source.slice(0, offset);
                            return /\bCY\s+\d{4}-$/.test(prefix) ? match : String(year);
                        });
                    }
                    if (updatedValue !== value) addOverride(sheetName, address, updatedValue);
                }
            }

            if (lowerName === 'sk plan page 01') {
                for (let row = 7; row <= Math.min(31, range.e.r); row++) {
                    for (let col = 2; col <= range.e.c; col++) {
                        const address = XLSX.utils.encode_cell({ r: row, c: col });
                        clearSampleCell(sheetName, sheet, address);
                    }
                }
            } else if (lowerName === 'sk plan page 02') {
                for (let row = 1; row <= Math.min(70, range.e.r); row++) {
                    if (rows[row].includes('OBJECT OF EXPENDITURE')) continue;
                    for (let col = 2; col <= range.e.c; col++) {
                        const address = XLSX.utils.encode_cell({ r: row, c: col });
                        clearSampleCell(sheetName, sheet, address);
                    }
                }
            } else if (lowerName === 'abyip') {
                rows.forEach((rowText, row) => {
                    const clusterCol = findLabelCell(sheet, row, 'YOUTH PARTICIPATION CLUSTER:');
                    const agendaCol = findLabelCell(sheet, row, 'AGENDA STATEMENT:');
                    const labelCol = Math.max(clusterCol, agendaCol);
                    if (labelCol >= 0) {
                        for (let col = labelCol + 1; col <= range.e.c; col++) {
                            const address = XLSX.utils.encode_cell({ r: row, c: col });
                            clearSampleCell(sheetName, sheet, address);
                        }
                    }

                    if (!rowText.includes('CENTER OF YOUTH PARTICIPATION')) return;
                    let dataStart = row + 2;
                    while (dataStart <= range.e.r && /^(PS|MOOE|CO|TOTAL)\b/.test(rows[dataStart].trim())) dataStart++;
                    for (let dataRow = dataStart; dataRow <= range.e.r; dataRow++) {
                        if (/PREPARED\s*(BY)?|ATTESTED|NOTED/.test(rows[dataRow])) break;
                        for (let col = 1; col <= range.e.c; col++) {
                            const address = XLSX.utils.encode_cell({ r: dataRow, c: col });
                            clearSampleCell(sheetName, sheet, address);
                        }
                    }
                });
            } else if (lowerName === 'cbydp') {
                rows.forEach((rowText, row) => {
                    const clusterCol = findLabelCell(sheet, row, 'YOUTH PARTICIPATION CLUSTER:');
                    const agendaCol = findLabelCell(sheet, row, 'AGENDA STATEMENT:');
                    const labelCol = Math.max(clusterCol, agendaCol);
                    if (labelCol >= 0) {
                        for (let col = labelCol + 1; col <= range.e.c; col++) {
                            const address = XLSX.utils.encode_cell({ r: row, c: col });
                            clearSampleCell(sheetName, sheet, address);
                        }
                    }
                    if (!rowText.includes('YOUTH DEVELOPMENT CONCERN')) return;
                    for (let dataRow = row + 2; dataRow <= range.e.r; dataRow++) {
                        if (/PREPARED\s*(BY)?|ATTESTED|NOTED/.test(rows[dataRow])) break;
                        for (let col = range.s.c; col <= range.e.c; col++) {
                            const address = XLSX.utils.encode_cell({ r: dataRow, c: col });
                            clearSampleCell(sheetName, sheet, address);
                        }
                    }
                });
            }

            if (lowerName === 'abyip' || lowerName === 'cbydp') {
                const tableRules = (config.templates[state.formKey].tableCopies || [])
                    .filter((rule) => rule && rule.sheet === sheetName &&
                        Array.isArray(rule.headerRows));
                tableRules.forEach((rule) => {
                    for (let templateRow = rule.sourceStartRow; templateRow <= rule.sourceEndRow; templateRow++) {
                        if (rule.headerRows.includes(templateRow)) continue;
                        for (let col = range.s.c; col <= range.e.c; col++) {
                            clearSampleCell(
                                sheetName,
                                sheet,
                                XLSX.utils.encode_cell({ r: templateRow - 1, c: col })
                            );
                        }
                    }
                });
            }

            clearSignatoryNames(sheetName, sheet, rows);
            for (let row = range.s.r; row <= range.e.r; row++) {
                for (let col = range.s.c; col <= range.e.c; col++) {
                    const address = XLSX.utils.encode_cell({ r: row, c: col });
                    const cell = sheet[address];
                    if (!cell || !cell.f) continue;
                    delete cell.v;
                    delete cell.w;
                    state.formulaCacheClears.add(cellKey(sheetName, address));
                }
            }
        });
    }

    function currentColumnWidth(sheet, column) {
        const info = sheet['!cols'] && sheet['!cols'][column];
        if (info && Number(info.wpx) > 0) return Number(info.wpx);
        if (info && Number(info.wch) > 0) return Math.round(Number(info.wch) * 7 + 5);
        return 80;
    }

    function currentRowHeight(sheet, row) {
        const info = sheet['!rows'] && sheet['!rows'][row];
        return info && Number(info.hpx) > 0 ? Number(info.hpx) : 20;
    }

    function setColumnWidth(sheetName, column, width) {
        const sheet = state.workbook.Sheets[sheetName];
        const columns = sheet['!cols'] || (sheet['!cols'] = []);
        const current = columns[column] || {};
        columns[column] = Object.assign({}, current, {
            wpx: width,
            wch: Math.max(0, (width - 5) / 7)
        });
        getSheetLayout(sheetName).columnWidths[String(column)] = width;
    }

    function setRowHeight(sheetName, row, height) {
        const sheet = state.workbook.Sheets[sheetName];
        const rows = sheet['!rows'] || (sheet['!rows'] = []);
        rows[row] = Object.assign({}, rows[row] || {}, {
            hpx: height,
            hpt: height * 0.75
        });
        getSheetLayout(sheetName).rowHeights[String(row)] = height;
    }

    function selectCell(address, focusCell) {
        const cell = XLSX.utils.decode_cell(address);
        state.selectedCell = cell;
        sheetContainer.querySelectorAll('.annual-sheet-cell.is-selected').forEach((item) => {
            item.classList.remove('is-selected');
        });
        const selected = sheetContainer.querySelector('[data-cell="' + address + '"]');
        if (selected) {
            selected.classList.add('is-selected');
            if (focusCell) selected.focus();
        }
    }

    function startColumnResize(event, table, column, columnWidths, range) {
        const startX = event.clientX;
        const startingWidth = columnWidths[column - range.s.c];
        const startingTableWidth = table.offsetWidth;
        const colElement = table.querySelector('col[data-column-index="' + column + '"]');
        if (!colElement) return;
        event.preventDefault();
        const onMove = (moveEvent) => {
            const width = Math.max(24, Math.min(1200, startingWidth + moveEvent.clientX - startX));
            colElement.style.width = width + 'px';
            const widthDelta = width - startingWidth;
            table.style.width = Math.max(48, startingTableWidth + widthDelta) + 'px';
            sheetContainer.style.width = table.style.width;
            const imageLayer = sheetContainer.querySelector('.annual-sheet-image-layer');
            if (imageLayer) imageLayer.style.width = table.style.width;
        };
        const onUp = (upEvent) => {
            document.removeEventListener('pointermove', onMove);
            document.removeEventListener('pointerup', onUp);
            setColumnWidth(state.currentSheet, column,
                Math.max(24, Math.min(1200, startingWidth + upEvent.clientX - startX)));
            renderSheet();
        };
        document.addEventListener('pointermove', onMove);
        document.addEventListener('pointerup', onUp);
    }

    function startRowResize(event, table, row, startingHeight) {
        const startY = event.clientY;
        const rowElement = table.querySelector('tr[data-row-index="' + row + '"]');
        if (!rowElement) return;
        event.preventDefault();
        const onMove = (moveEvent) => {
            const height = Math.max(12, Math.min(600, startingHeight + moveEvent.clientY - startY));
            rowElement.style.height = height + 'px';
        };
        const onUp = (upEvent) => {
            document.removeEventListener('pointermove', onMove);
            document.removeEventListener('pointerup', onUp);
            setRowHeight(state.currentSheet, row,
                Math.max(12, Math.min(600, startingHeight + upEvent.clientY - startY)));
            renderSheet();
        };
        document.addEventListener('pointermove', onMove);
        document.addEventListener('pointerup', onUp);
    }

    function renderTabs() {
        sheetTabs.innerHTML = '';
        state.visiblePages.forEach((page, pageIndex) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = page.label || page.sheet;
            button.className = 'shrink-0 rounded-lg px-3 py-2 text-xs font-semibold ' +
                (pageIndex === state.currentPageIndex ? 'bg-blue-700 text-white' : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100');
            button.addEventListener('click', () => {
                collectCurrentCells();
                state.currentPageIndex = pageIndex;
                state.currentSheet = page.sheet;
                const range = XLSX.utils.decode_range(state.workbook.Sheets[page.sheet]['!ref'] || 'A1:A1');
                const firstPageRow = Number.isInteger(page.startRow)
                    ? Math.max(range.s.r, page.startRow - 1)
                    : range.s.r;
                state.selectedCell = { r: firstPageRow, c: range.s.c };
                renderTabs();
                renderSheet();
            });
            sheetTabs.appendChild(button);
        });
        updateAddTableButton(false);
    }

    function getMergeMap(sheet) {
        const map = new Map();
        const covered = new Set();
        (sheet['!merges'] || []).forEach((merge) => {
            const start = XLSX.utils.encode_cell(merge.s);
            map.set(start, merge);
            for (let row = merge.s.r; row <= merge.e.r; row++) {
                for (let col = merge.s.c; col <= merge.e.c; col++) {
                    if (row !== merge.s.r || col !== merge.s.c) {
                        covered.add(XLSX.utils.encode_cell({ r: row, c: col }));
                    }
                }
            }
        });
        return { map, covered };
    }

    function renderSheet() {
        const sheet = state.workbook.Sheets[state.currentSheet];
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        const page = state.visiblePages[state.currentPageIndex];
        const firstPageRow = page && Number.isInteger(page.startRow)
            ? Math.max(range.s.r, page.startRow - 1)
            : range.s.r;
        const lastPageRow = page && Number.isInteger(page.endRow)
            ? Math.min(range.e.r, page.endRow - 1)
            : range.e.r;
        const merges = getMergeMap(sheet);
        const table = document.createElement('table');
        table.className = 'annual-sheet-table';
        const rowHeaderWidth = 48;
        const columnHeaderHeight = 26;
        const columnWidths = [];
        const hiddenColumns = new Set();
        const hiddenRows = new Set();
        let tableWidth = rowHeaderWidth;
        const columnGroup = document.createElement('colgroup');
        const rowHeaderColumn = document.createElement('col');
        rowHeaderColumn.style.width = rowHeaderWidth + 'px';
        columnGroup.appendChild(rowHeaderColumn);
        for (let col = range.s.c; col <= range.e.c; col++) {
            const column = sheet['!cols'] && sheet['!cols'][col];
            if (column && column.hidden) {
                hiddenColumns.add(col);
                columnWidths.push(0);
                continue;
            }
            const width = currentColumnWidth(sheet, col);
            columnWidths.push(width);
            tableWidth += width;
            const colElement = document.createElement('col');
            colElement.dataset.columnIndex = String(col);
            colElement.style.width = width + 'px';
            columnGroup.appendChild(colElement);
        }
        table.appendChild(columnGroup);
        table.style.width = tableWidth + 'px';
        for (let row = range.s.r; row <= range.e.r; row++) {
            const rowInfo = sheet['!rows'] && sheet['!rows'][row];
            if (rowInfo && rowInfo.hidden) hiddenRows.add(row);
        }
        const visibleSpan = (start, end, hidden, rangeStart, rangeEnd) => {
            let count = 0;
            for (let index = Math.max(start, rangeStart); index <= Math.min(end, rangeEnd); index++) {
                if (!hidden.has(index)) count++;
            }
            return Math.max(1, count);
        };

        const head = document.createElement('thead');
        const headerRow = document.createElement('tr');
        const corner = document.createElement('th');
        corner.className = 'annual-sheet-corner';
        corner.textContent = '';
        headerRow.appendChild(corner);
        for (let col = range.s.c; col <= range.e.c; col++) {
            if (hiddenColumns.has(col)) continue;
            const header = document.createElement('th');
            header.className = 'annual-sheet-column-header';
            header.dataset.columnIndex = String(col);
            header.dataset.resizeColumn = 'true';
            header.textContent = XLSX.utils.encode_col(col);
            header.style.width = columnWidths[col - range.s.c] + 'px';
            headerRow.appendChild(header);
        }
        head.appendChild(headerRow);
        table.appendChild(head);

        const body = document.createElement('tbody');
        for (let row = firstPageRow; row <= lastPageRow; row++) {
            const tr = document.createElement('tr');
            tr.dataset.rowIndex = String(row);
            if (hiddenRows.has(row)) continue;
            tr.style.height = currentRowHeight(sheet, row) + 'px';
            const rowHeader = document.createElement('th');
            rowHeader.className = 'annual-sheet-row-header';
            rowHeader.dataset.rowIndex = String(row);
            rowHeader.dataset.resizeRow = 'true';
            rowHeader.textContent = String(row + 1);
            tr.appendChild(rowHeader);
            for (let col = range.s.c; col <= range.e.c; col++) {
                if (hiddenColumns.has(col)) continue;
                const address = XLSX.utils.encode_cell({ r: row, c: col });
                if (merges.covered.has(address)) continue;
                const cell = sheet[address];
                const td = document.createElement('td');
                td.className = 'annual-sheet-cell';
                td.dataset.cell = address;
                td.dataset.rowIndex = String(row);
                td.dataset.columnIndex = String(col);
                if (state.selectedCell && state.selectedCell.r === row && state.selectedCell.c === col) {
                    td.classList.add('is-selected');
                }
                const styleId = state.cellStyleIds[state.currentSheet] &&
                    Object.prototype.hasOwnProperty.call(state.cellStyleIds[state.currentSheet], address)
                    ? state.cellStyleIds[state.currentSheet][address]
                    : 0;
                td.dataset.styleId = String(styleId);
                Object.assign(td.style, state.styleDefinitions[styleId] || {});
                if (cell && cell.f) {
                    td.dataset.formula = 'true';
                    td.title = 'Formula cell (read-only)';
                } else {
                    td.contentEditable = config.readOnly ? 'false' : 'true';
                    td.spellcheck = false;
                }
                td.textContent = getCellValue(cell);
                const merge = merges.map.get(address);
                if (merge) {
                    td.colSpan = visibleSpan(merge.s.c, merge.e.c, hiddenColumns, range.s.c, range.e.c);
                    td.rowSpan = visibleSpan(merge.s.r, merge.e.r, hiddenRows, firstPageRow, lastPageRow);
                }
                tr.appendChild(td);
            }
            body.appendChild(tr);
        }
        table.appendChild(body);

        sheetContainer.style.position = 'relative';
        sheetContainer.style.width = tableWidth + 'px';
        sheetContainer.replaceChildren(table);
        table.addEventListener('click', (event) => {
            const cell = event.target.closest('.annual-sheet-cell[data-cell]');
            if (cell) {
                selectCell(cell.dataset.cell, false);
                return;
            }
            const columnHeader = event.target.closest('[data-column-index][data-resize-column]');
            if (columnHeader) {
                const row = state.selectedCell ? state.selectedCell.r : firstPageRow;
                selectCell(XLSX.utils.encode_cell({ r: row, c: Number(columnHeader.dataset.columnIndex) }), false);
                return;
            }
            const rowHeader = event.target.closest('[data-row-index][data-resize-row]');
            if (rowHeader) {
                const firstColumn = Array.from({ length: range.e.c - range.s.c + 1 }, (_, index) => range.s.c + index)
                    .find((column) => !hiddenColumns.has(column));
                if (typeof firstColumn === 'number') {
                    selectCell(XLSX.utils.encode_cell({ r: Number(rowHeader.dataset.rowIndex), c: firstColumn }), false);
                }
            }
        });
        table.addEventListener('pointerdown', (event) => {
            if (config.readOnly) return;
            const columnHeader = event.target.closest('[data-column-index][data-resize-column]');
            if (columnHeader && event.offsetX >= columnHeader.clientWidth - 8) {
                const column = Number(columnHeader.dataset.columnIndex);
                startColumnResize(event, table, column, columnWidths, range);
                return;
            }
            const rowHeader = event.target.closest('[data-row-index][data-resize-row]');
            if (rowHeader && event.offsetY >= rowHeader.clientHeight - 8) {
                const row = Number(rowHeader.dataset.rowIndex);
                startRowResize(event, table, row, currentRowHeight(sheet, row));
                return;
            }

            const cell = event.target.closest('.annual-sheet-cell[data-cell]');
            if (!cell) return;
            const bounds = cell.getBoundingClientRect();
            const distanceToRight = bounds.right - event.clientX;
            const distanceToBottom = bounds.bottom - event.clientY;
            const nearRightEdge = distanceToRight >= 0 && distanceToRight <= 6;
            const nearBottomEdge = distanceToBottom >= 0 && distanceToBottom <= 6;
            if (!nearRightEdge && !nearBottomEdge) return;

            const visibleColumns = Array.from(
                { length: range.e.c - range.s.c + 1 },
                (_, index) => range.s.c + index
            ).filter((column) => !hiddenColumns.has(column));
            const visibleRows = Array.from(
                { length: lastPageRow - firstPageRow + 1 },
                (_, index) => firstPageRow + index
            ).filter((row) => !hiddenRows.has(row));
            const cellColumn = Number(cell.dataset.columnIndex);
            const cellRow = Number(cell.dataset.rowIndex);
            const columnPosition = visibleColumns.indexOf(cellColumn);
            const rowPosition = visibleRows.indexOf(cellRow);
            const resizedColumn = visibleColumns[columnPosition + cell.colSpan - 1];
            const resizedRow = visibleRows[rowPosition + cell.rowSpan - 1];

            if (nearRightEdge && (!nearBottomEdge || distanceToRight <= distanceToBottom) &&
                typeof resizedColumn === 'number') {
                startColumnResize(event, table, resizedColumn, columnWidths, range);
            } else if (nearBottomEdge && typeof resizedRow === 'number') {
                startRowResize(event, table, resizedRow, currentRowHeight(sheet, resizedRow));
            }
        });

        const sheetImages = state.imagesBySheet[state.currentSheet] || [];
        if (sheetImages.length === 0) return;

        const imageLayer = document.createElement('div');
        imageLayer.className = 'annual-sheet-image-layer';
        imageLayer.style.width = tableWidth + 'px';
        imageLayer.style.height = table.offsetHeight + 'px';

        const columnPosition = (column, offset) => {
            let position = rowHeaderWidth + offset / 9525;
            for (let current = range.s.c; current < column; current++) {
                if (!hiddenColumns.has(current)) {
                    position += current >= range.s.c && current <= range.e.c
                        ? columnWidths[current - range.s.c]
                        : 80;
                }
            }
            return position;
        };
        const rowPosition = (row, offset) => {
            let position = columnHeaderHeight + offset / 9525;
            for (let current = range.s.r; current < row; current++) {
                const info = sheet['!rows'] && sheet['!rows'][current];
                if (!info || !info.hidden) {
                    position += info && Number(info.hpx) > 0 ? Number(info.hpx) : 20;
                }
            }
            return position;
        };

        sheetImages.forEach((image) => {
            const left = columnPosition(image.from.col, image.from.colOffset);
            const top = rowPosition(image.from.row, image.from.rowOffset);
            const right = image.to
                ? columnPosition(image.to.col, image.to.colOffset)
                : left + image.width / 9525;
            const bottom = image.to
                ? rowPosition(image.to.row, image.to.rowOffset)
                : top + image.height / 9525;
            const img = document.createElement('img');
            img.src = image.source;
            img.alt = 'Workbook image';
            img.draggable = false;
            img.style.left = left + 'px';
            img.style.top = top + 'px';
            img.style.width = Math.max(1, right - left) + 'px';
            img.style.height = Math.max(1, bottom - top) + 'px';
            imageLayer.appendChild(img);
        });

        sheetContainer.appendChild(imageLayer);
    }

    function collectCurrentCells() {
        if (!state.workbook || !state.currentSheet) return;
        const sheet = state.workbook.Sheets[state.currentSheet];
        sheetContainer.querySelectorAll('[data-cell]').forEach((td) => {
            if (td.dataset.formula === 'true') return;
            const address = td.dataset.cell;
            const value = td.innerText.replace(/\r\n/g, '\n');
            const key = cellKey(state.currentSheet, address);
            const original = state.originalValues[key] ?? '';
            if (value !== original || Object.prototype.hasOwnProperty.call(state.edits, key)) {
                state.edits[key] = value;
                setCellValue(sheet, address, value);
            }
        });
    }

    function setBusy(busy) {
        saveButton.disabled = busy;
        exportButton.disabled = busy;
        updateAddTableButton(busy);
        [
            addRowAboveButton, addRowButton, addColumnBeforeButton, addColumnAfterButton,
            clearCellButton, deleteRowButton, deleteColumnButton
        ].forEach((button) => {
            if (button) button.disabled = busy || !state.selectedCell;
        });
        saveButton.classList.toggle('opacity-60', busy);
        exportButton.classList.toggle('opacity-60', busy);
    }

    async function saveCurrentForm(showSuccess) {
        collectCurrentCells();
        setBusy(true);
        clearAlert(editorAlert);
        try {
            const layout = {};
            state.visibleSheets.forEach((sheetName) => {
                layout[sheetName] = state.layoutChanges[sheetName] || {
                    rows: [],
                    columns: [],
                    rowOperations: [],
                    columnOperations: [],
                    rowHeights: {},
                    columnWidths: {}
                };
            });
            const response = await fetch(config.basePath + 'api/annual/save', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Annual-CSRF': config.csrfToken
                },
                body: JSON.stringify({
                    folder: config.folder,
                    form: state.formKey,
                    cells: state.edits,
                    layout
                })
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to save this annual form.');
            }
            config.savedForms[state.formKey] = { cells: Object.assign({}, state.edits), layout };
            const status = document.getElementById('annualFormStatus-' + state.formKey);
            if (status) status.textContent = 'Draft saved';
            if (showSuccess) showAlert(editorAlert, result.message, false);
        } catch (error) {
            showAlert(editorAlert, error.message || 'Unable to save this annual form.', true);
            throw error;
        } finally {
            setBusy(false);
        }
    }

    function columnNumber(address) {
        const letters = address.match(/^[A-Z]+/)[0];
        let number = 0;
        for (let i = 0; i < letters.length; i++) {
            number = number * 26 + letters.charCodeAt(i) - 64;
        }
        return number;
    }

    function splitCellKey(key) {
        const separator = key.lastIndexOf(':');
        return {
            sheetName: key.slice(0, separator),
            address: key.slice(separator + 1)
        };
    }

    function setXmlCell(sheetDocument, address, value, styleId) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const sheetData = sheetDocument.getElementsByTagNameNS(ns, 'sheetData')[0];
        if (!sheetData) throw new Error('The workbook contains an invalid worksheet.');

        const match = address.match(/^([A-Z]+)([1-9][0-9]*)$/);
        if (!match) throw new Error('Invalid workbook cell address: ' + address);
        const rowNumber = Number(match[2]);
        let row = Array.from(sheetData.getElementsByTagNameNS(ns, 'row')).find((item) => Number(item.getAttribute('r')) === rowNumber);
        if (!row) {
            row = sheetDocument.createElementNS(ns, 'row');
            row.setAttribute('r', String(rowNumber));
            const nextRow = Array.from(sheetData.getElementsByTagNameNS(ns, 'row')).find((item) => Number(item.getAttribute('r')) > rowNumber);
            sheetData.insertBefore(row, nextRow || null);
        }

        let cell = Array.from(row.getElementsByTagNameNS(ns, 'c')).find((item) => item.getAttribute('r') === address);
        if (!cell) {
            cell = sheetDocument.createElementNS(ns, 'c');
            cell.setAttribute('r', address);
            const column = columnNumber(address);
            const nextCell = Array.from(row.getElementsByTagNameNS(ns, 'c')).find((item) => columnNumber(item.getAttribute('r')) > column);
            row.insertBefore(cell, nextCell || null);
        }

        if (typeof styleId === 'number') {
            if (styleId > 0) cell.setAttribute('s', String(styleId));
            else cell.removeAttribute('s');
        }
        while (cell.firstChild) cell.removeChild(cell.firstChild);
        cell.removeAttribute('t');
        if (value === '') return;

        if (/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/.test(value) && !/^0\d+/.test(value)) {
            const valueNode = sheetDocument.createElementNS(ns, 'v');
            valueNode.textContent = value;
            cell.appendChild(valueNode);
            return;
        }

        cell.setAttribute('t', 'inlineStr');
        const inlineNode = sheetDocument.createElementNS(ns, 'is');
        const textNode = sheetDocument.createElementNS(ns, 't');
        if (/^\s|\s$/.test(value)) {
            textNode.setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        }
        textNode.textContent = value;
        inlineNode.appendChild(textNode);
        cell.appendChild(inlineNode);
    }

    function shiftXmlCellAddress(address, axis, insertAt) {
        return shiftCellAddress(address.replace(/\$/g, ''), axis, insertAt, 1);
    }

    function shiftXmlRange(reference, axis, insertAt) {
        const parts = reference.split(':');
        return parts.map((part) => shiftXmlCellAddress(part, axis, insertAt)).join(':');
    }

    function shiftXmlCellReferences(sheetDocument, axis, insertAt) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'c')).forEach((cell) => {
            if (cell.hasAttribute('r')) {
                cell.setAttribute('r', shiftXmlCellAddress(cell.getAttribute('r'), axis, insertAt));
            }
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'mergeCell')).forEach((merge) => {
            const range = XLSX.utils.decode_range(merge.getAttribute('ref'));
            if (range.s[axis] >= insertAt) {
                range.s[axis]++;
                range.e[axis]++;
            } else if (range.e[axis] >= insertAt) {
                range.e[axis]++;
            }
            merge.setAttribute('ref', XLSX.utils.encode_range(range));
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'dimension')).forEach((dimension) => {
            dimension.setAttribute('ref', shiftXmlRange(dimension.getAttribute('ref'), axis, insertAt));
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'selection')).forEach((selection) => {
            ['activeCell', 'sqref'].forEach((attribute) => {
                if (!selection.hasAttribute(attribute)) return;
                selection.setAttribute(attribute, selection.getAttribute(attribute).split(/\s+/).map((range) =>
                    shiftXmlRange(range, axis, insertAt)).join(' '));
            });
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'autoFilter')).forEach((filter) => {
            if (filter.hasAttribute('ref')) {
                filter.setAttribute('ref', shiftXmlRange(filter.getAttribute('ref'), axis, insertAt));
            }
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'conditionalFormatting')).forEach((formatting) => {
            if (formatting.hasAttribute('sqref')) {
                formatting.setAttribute('sqref', formatting.getAttribute('sqref').split(/\s+/).map((range) =>
                    shiftXmlRange(range, axis, insertAt)).join(' '));
            }
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'dataValidation')).forEach((validation) => {
            if (validation.hasAttribute('sqref')) {
                validation.setAttribute('sqref', validation.getAttribute('sqref').split(/\s+/).map((range) =>
                    shiftXmlRange(range, axis, insertAt)).join(' '));
            }
        });
        if (axis === 'r') {
            Array.from(sheetDocument.getElementsByTagNameNS(ns, 'rowBreaks')).forEach((breaks) => {
                Array.from(breaks.getElementsByTagNameNS(ns, 'brk')).forEach((breakElement) => {
                    const id = Number(breakElement.getAttribute('id'));
                    if (id >= insertAt + 1) breakElement.setAttribute('id', String(id + 1));
                });
            });
        } else {
            Array.from(sheetDocument.getElementsByTagNameNS(ns, 'row')).forEach((row) => {
                const spans = row.getAttribute('spans');
                if (!spans) return;
                row.setAttribute('spans', spans.split(':').map((value) => {
                    let column = Number(value);
                    if (column >= insertAt + 1) column++;
                    return String(column);
                }).join(':'));
            });
        }
    }

    function createXmlCell(sheetDocument, row, column, styleId) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const cell = sheetDocument.createElementNS(ns, 'c');
        cell.setAttribute('r', XLSX.utils.encode_cell({ r: row, c: column }));
        if (Number(styleId) > 0) cell.setAttribute('s', String(styleId));
        return cell;
    }

    function getUnfilledXmlStyleId(stylesDocument, styleId, styleIds) {
        const sourceId = Number(styleId);
        if (!Number.isInteger(sourceId) || sourceId < 0) return styleId;
        if (styleIds.has(sourceId)) return styleIds.get(sourceId);
        const cellFormats = stylesDocument.getElementsByTagNameNS(spreadsheetNamespace, 'cellXfs')[0];
        if (!cellFormats) throw new Error('The workbook contains invalid cell formatting data.');
        const formats = Array.from(cellFormats.children).filter((format) => format.localName === 'xf');
        const sourceFormat = formats[sourceId];
        if (!sourceFormat || Number(sourceFormat.getAttribute('fillId') || 0) === 0) {
            styleIds.set(sourceId, sourceId);
            return sourceId;
        }
        const format = sourceFormat.cloneNode(true);
        format.setAttribute('fillId', '0');
        format.removeAttribute('applyFill');
        cellFormats.appendChild(format);
        cellFormats.setAttribute('count', String(formats.length + 1));
        const unfilledId = formats.length;
        styleIds.set(sourceId, unfilledId);
        return unfilledId;
    }

    function getExportStyleId(styleId, stylesDocument, styleIds) {
        const sourceId = state.unfilledStyleSources[styleId];
        return typeof sourceId === 'number'
            ? getUnfilledXmlStyleId(stylesDocument, sourceId, styleIds)
            : styleId;
    }

    function insertXmlRow(sheetDocument, insertAt, templateIndex, stylesDocument, styleIds) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const sheetData = sheetDocument.getElementsByTagNameNS(ns, 'sheetData')[0];
        const rowNumber = insertAt + 1;
        const templateNumber = Number.isInteger(templateIndex)
            ? templateIndex + 1
            : Math.max(1, insertAt);
        const templateRow = Array.from(sheetData.getElementsByTagNameNS(ns, 'row'))
            .find((row) => Number(row.getAttribute('r')) === templateNumber);
        const templateMerges = Array.from(sheetDocument.getElementsByTagNameNS(ns, 'mergeCell'))
            .map((merge) => XLSX.utils.decode_range(merge.getAttribute('ref')))
            .filter((range) => range.s.r === templateNumber - 1 && range.e.r === templateNumber - 1)
            .map((range) => ({ startColumn: range.s.c, endColumn: range.e.c }));
        const templateCells = templateRow
            ? Array.from(templateRow.getElementsByTagNameNS(ns, 'c')).map((cell) => ({
                column: XLSX.utils.decode_cell(cell.getAttribute('r')).c,
                styleId: cell.getAttribute('s')
            }))
            : [];
        const templateAttributes = templateRow
            ? Array.from(templateRow.attributes).filter((attribute) =>
                !['r', 'spans', 's', 'customFormat'].includes(attribute.name))
                .map((attribute) => [attribute.name, attribute.value])
            : [];

        shiftXmlCellReferences(sheetDocument, 'r', insertAt);
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'row')).forEach((row) => {
            const rowIndex = Number(row.getAttribute('r'));
            if (rowIndex >= rowNumber) row.setAttribute('r', String(rowIndex + 1));
        });

        const newRow = sheetDocument.createElementNS(ns, 'row');
        newRow.setAttribute('r', String(rowNumber));
        templateAttributes.forEach(([name, value]) => newRow.setAttribute(name, value));
        templateCells.forEach(({ column, styleId }) => {
            newRow.appendChild(createXmlCell(
                sheetDocument,
                rowNumber - 1,
                column,
                getUnfilledXmlStyleId(stylesDocument, styleId, styleIds)
            ));
        });
        const nextRow = Array.from(sheetData.getElementsByTagNameNS(ns, 'row'))
            .find((row) => Number(row.getAttribute('r')) > rowNumber);
        sheetData.insertBefore(newRow, nextRow || null);
        if (templateMerges.length > 0) {
            const mergeContainer = sheetDocument.getElementsByTagNameNS(ns, 'mergeCells')[0];
            if (!mergeContainer) throw new Error('The worksheet is missing its merged-cell definitions.');
            templateMerges.forEach((merge) => {
                const mergeCell = sheetDocument.createElementNS(ns, 'mergeCell');
                mergeCell.setAttribute(
                    'ref',
                    XLSX.utils.encode_range({
                        s: { r: insertAt, c: merge.startColumn },
                        e: { r: insertAt, c: merge.endColumn }
                    })
                );
                mergeContainer.appendChild(mergeCell);
            });
            mergeContainer.setAttribute(
                'count',
                String(mergeContainer.getElementsByTagNameNS(ns, 'mergeCell').length)
            );
        }
    }

    function insertXmlSpacerRow(sheetDocument, insertAt) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const sheetData = sheetDocument.getElementsByTagNameNS(ns, 'sheetData')[0];
        if (!sheetData) throw new Error('The workbook contains an invalid worksheet.');
        const rowNumber = insertAt + 1;
        shiftXmlCellReferences(sheetDocument, 'r', insertAt);
        Array.from(sheetData.getElementsByTagNameNS(ns, 'row')).forEach((row) => {
            const rowIndex = Number(row.getAttribute('r'));
            if (rowIndex >= rowNumber) row.setAttribute('r', String(rowIndex + 1));
        });
        const spacerRow = sheetDocument.createElementNS(ns, 'row');
        spacerRow.setAttribute('r', String(rowNumber));
        const nextRow = Array.from(sheetData.getElementsByTagNameNS(ns, 'row'))
            .find((row) => Number(row.getAttribute('r')) > rowNumber);
        sheetData.insertBefore(spacerRow, nextRow || null);
    }

    function shiftTableXmlRanges(sheetDocument, operation, targetSheet) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const shiftRange = (reference) => shiftTableFormulaReferences(
            reference,
            targetSheet,
            operation.index,
            operation.tableEndRow,
            operation.startColumn,
            operation.endColumn,
            targetSheet
        );
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'selection')).forEach((selection) => {
            ['activeCell', 'sqref'].forEach((attribute) => {
                if (!selection.hasAttribute(attribute)) return;
                selection.setAttribute(attribute, selection.getAttribute(attribute).split(/\s+/)
                    .map(shiftRange).join(' '));
            });
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'autoFilter')).forEach((filter) => {
            if (filter.hasAttribute('ref')) filter.setAttribute('ref', shiftRange(filter.getAttribute('ref')));
        });
        ['conditionalFormatting', 'dataValidation'].forEach((elementName) => {
            Array.from(sheetDocument.getElementsByTagNameNS(ns, elementName)).forEach((element) => {
                if (!element.hasAttribute('sqref')) return;
                element.setAttribute('sqref', element.getAttribute('sqref').split(/\s+/)
                    .map(shiftRange).join(' '));
            });
        });
    }

    function insertXmlTableRow(sheetDocument, operation, stylesDocument, styleIds) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const sheetData = sheetDocument.getElementsByTagNameNS(ns, 'sheetData')[0];
        if (!sheetData) throw new Error('The workbook contains an invalid worksheet.');
        const insertAt = operation.index;
        const tableEndRow = operation.tableEndRow;
        const startColumn = operation.startColumn;
        const endColumn = operation.endColumn;
        const destinationRow = tableEndRow + 2;
        const templateNumber = operation.templateIndex + 1;
        const templateRow = Array.from(sheetData.getElementsByTagNameNS(ns, 'row'))
            .find((row) => Number(row.getAttribute('r')) === templateNumber);
        const templateStyles = new Map();
        if (templateRow) {
            Array.from(templateRow.getElementsByTagNameNS(ns, 'c')).forEach((cell) => {
                const column = XLSX.utils.decode_cell(cell.getAttribute('r')).c;
                if (column >= startColumn && column <= endColumn) {
                    templateStyles.set(column, cell.getAttribute('s'));
                }
            });
        }

        const destination = Array.from(sheetData.getElementsByTagNameNS(ns, 'row'))
            .find((row) => Number(row.getAttribute('r')) === destinationRow);
        if (destination) {
            Array.from(destination.getElementsByTagNameNS(ns, 'c')).forEach((cell) => {
                const coordinate = XLSX.utils.decode_cell(cell.getAttribute('r'));
                if (coordinate.c < startColumn || coordinate.c > endColumn) return;
                const hasValue = Array.from(cell.childNodes).some((node) =>
                    node.namespaceURI === ns &&
                    ((node.localName === 'v' && node.textContent !== '') ||
                        (node.localName === 'is' && node.textContent !== '') ||
                        node.localName === 'f'));
                if (hasValue || Number(cell.getAttribute('s')) > 0) {
                    throw new Error('There is already content or formatting below this table, so a table row cannot be added there.');
                }
                cell.remove();
            });
        }

        Array.from(sheetData.getElementsByTagNameNS(ns, 'c')).forEach((cell) => {
            const coordinate = XLSX.utils.decode_cell(cell.getAttribute('r'));
            if (coordinate.c >= startColumn && coordinate.c <= endColumn &&
                coordinate.r >= insertAt && coordinate.r <= tableEndRow) {
                coordinate.r++;
                cell.setAttribute('r', XLSX.utils.encode_cell(coordinate));
            }
        });

        const insertionRowNumber = insertAt + 1;
        let insertionRow = Array.from(sheetData.getElementsByTagNameNS(ns, 'row'))
            .find((row) => Number(row.getAttribute('r')) === insertionRowNumber);
        if (!insertionRow) {
            insertionRow = sheetDocument.createElementNS(ns, 'row');
            insertionRow.setAttribute('r', String(insertionRowNumber));
            const nextRow = Array.from(sheetData.getElementsByTagNameNS(ns, 'row'))
                .find((row) => Number(row.getAttribute('r')) > insertionRowNumber);
            sheetData.insertBefore(insertionRow, nextRow || null);
        }
        for (let column = startColumn; column <= endColumn; column++) {
            insertionRow.appendChild(createXmlCell(
                sheetDocument,
                insertAt,
                column,
                getUnfilledXmlStyleId(stylesDocument, templateStyles.get(column), styleIds)
            ));
        }
        Array.from(sheetData.getElementsByTagNameNS(ns, 'row')).forEach((row) => {
            const cells = Array.from(row.getElementsByTagNameNS(ns, 'c'));
            cells.sort((left, right) =>
                XLSX.utils.decode_cell(left.getAttribute('r')).c -
                XLSX.utils.decode_cell(right.getAttribute('r')).c);
            const followingElement = Array.from(row.children).find((child) =>
                child.namespaceURI !== ns || child.localName !== 'c');
            cells.forEach((cell) => cell.remove());
            cells.forEach((cell) => row.insertBefore(cell, followingElement || null));
            if (row.hasAttribute('spans') && cells.length > 0) {
                const columns = cells.map((cell) => XLSX.utils.decode_cell(cell.getAttribute('r')).c + 1);
                row.setAttribute('spans', Math.min.apply(null, columns) + ':' + Math.max.apply(null, columns));
            } else if (cells.length === 0) {
                row.removeAttribute('spans');
            }
        });

        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'mergeCell')).forEach((merge) => {
            const range = XLSX.utils.decode_range(merge.getAttribute('ref'));
            if (range.s.c < startColumn || range.e.c > endColumn) return;
            if (range.s.r >= insertAt && range.s.r <= tableEndRow) {
                range.s.r++;
                range.e.r++;
            } else if (range.s.r < insertAt && range.e.r >= insertAt) {
                range.e.r++;
            }
            merge.setAttribute('ref', XLSX.utils.encode_range(range));
        });
        shiftTableXmlRanges(sheetDocument, operation, operation.sheetName);
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'dimension')).forEach((dimension) => {
            const range = XLSX.utils.decode_range(dimension.getAttribute('ref'));
            range.e.r = Math.max(range.e.r, tableEndRow + 1);
            dimension.setAttribute('ref', XLSX.utils.encode_range(range));
        });
    }

    function insertXmlColumn(sheetDocument, insertAt, stylesDocument, styleIds) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const sheetData = sheetDocument.getElementsByTagNameNS(ns, 'sheetData')[0];
        const insertColumnNumber = insertAt + 1;
        const sourceColumnNumber = Math.max(1, insertAt);
        const sourceColumn = Array.from(sheetDocument.getElementsByTagNameNS(ns, 'col'))
            .find((column) => Number(column.getAttribute('min')) <= sourceColumnNumber &&
                Number(column.getAttribute('max')) >= sourceColumnNumber);
        const templateCells = new Map();
        Array.from(sheetData.getElementsByTagNameNS(ns, 'row')).forEach((row) => {
            const sourceCell = Array.from(row.getElementsByTagNameNS(ns, 'c')).find((cell) =>
                XLSX.utils.decode_cell(cell.getAttribute('r')).c === sourceColumnNumber - 1);
            templateCells.set(Number(row.getAttribute('r')), sourceCell ? sourceCell.getAttribute('s') : '');
        });

        shiftXmlCellReferences(sheetDocument, 'c', insertAt);
        const columnsElement = sheetDocument.getElementsByTagNameNS(ns, 'cols')[0] ||
            sheetDocument.createElementNS(ns, 'cols');
        if (!columnsElement.parentNode) {
            const sheetFormat = sheetDocument.getElementsByTagNameNS(ns, 'sheetFormatPr')[0];
            sheetData.parentNode.insertBefore(columnsElement, sheetFormat ? sheetFormat.nextSibling : sheetData);
        }
        const originalColumns = Array.from(columnsElement.getElementsByTagNameNS(ns, 'col'));
        const rewrittenColumns = [];
        let insertedColumn = false;
        originalColumns.forEach((column) => {
            const min = Number(column.getAttribute('min'));
            const max = Number(column.getAttribute('max'));
            const cloneWithRange = (from, to) => {
                const clone = column.cloneNode(false);
                clone.setAttribute('min', String(from));
                clone.setAttribute('max', String(to));
                rewrittenColumns.push(clone);
                return clone;
            };
            if (max < insertColumnNumber) {
                rewrittenColumns.push(column.cloneNode(false));
                return;
            }
            if (min >= insertColumnNumber) {
                const shifted = cloneWithRange(min + 1, max + 1);
                rewrittenColumns[rewrittenColumns.length - 1] = shifted;
                return;
            }
            cloneWithRange(min, insertColumnNumber - 1);
            const inserted = column.cloneNode(false);
            inserted.setAttribute('min', String(insertColumnNumber));
            inserted.setAttribute('max', String(insertColumnNumber));
            inserted.removeAttribute('style');
            rewrittenColumns.push(inserted);
            insertedColumn = true;
            if (max >= insertColumnNumber) cloneWithRange(insertColumnNumber + 1, max + 1);
        });
        if (!insertedColumn) {
            const inserted = sourceColumn
                ? sourceColumn.cloneNode(false)
                : sheetDocument.createElementNS(ns, 'col');
            inserted.setAttribute('min', String(insertColumnNumber));
            inserted.setAttribute('max', String(insertColumnNumber));
            inserted.removeAttribute('style');
            if (!inserted.hasAttribute('width')) {
                inserted.setAttribute('width', '8.43');
                inserted.setAttribute('customWidth', '1');
            }
            rewrittenColumns.push(inserted);
        }
        rewrittenColumns.sort((left, right) => Number(left.getAttribute('min')) - Number(right.getAttribute('min')));
        while (columnsElement.firstChild) columnsElement.removeChild(columnsElement.firstChild);
        rewrittenColumns.forEach((column) => columnsElement.appendChild(column));

        Array.from(sheetData.getElementsByTagNameNS(ns, 'row')).forEach((row) => {
            const rowNumber = Number(row.getAttribute('r'));
            const styleId = templateCells.get(rowNumber);
            const newCell = createXmlCell(
                sheetDocument,
                rowNumber - 1,
                insertAt,
                getUnfilledXmlStyleId(stylesDocument, styleId, styleIds)
            );
            const nextCell = Array.from(row.getElementsByTagNameNS(ns, 'c')).find((cell) =>
                XLSX.utils.decode_cell(cell.getAttribute('r')).c > insertAt);
            row.insertBefore(newCell, nextCell || null);
        });
    }

    function deleteXmlRangeReference(reference, axis, deleteAt, keepDeletedCell) {
        const range = XLSX.utils.decode_range(reference.replace(/\$/g, ''));
        if (range.s[axis] > deleteAt) {
            range.s[axis]--;
            range.e[axis]--;
        } else if (range.e[axis] >= deleteAt) {
            if (range.s[axis] === deleteAt && range.e[axis] === deleteAt) {
                if (!keepDeletedCell) return null;
            } else {
                range.e[axis]--;
            }
        }
        return XLSX.utils.encode_range(range);
    }

    function deleteXmlWorksheetReferences(sheetDocument, axis, deleteAt) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'mergeCell')).forEach((merge) => {
            const reference = deleteXmlRangeReference(merge.getAttribute('ref'), axis, deleteAt, false);
            const range = reference && XLSX.utils.decode_range(reference);
            if (reference && (range.s.r !== range.e.r || range.s.c !== range.e.c)) {
                merge.setAttribute('ref', reference);
            } else {
                merge.remove();
            }
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'dimension')).forEach((dimension) => {
            dimension.setAttribute('ref',
                deleteXmlRangeReference(dimension.getAttribute('ref'), axis, deleteAt, true));
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'selection')).forEach((selection) => {
            ['activeCell', 'sqref'].forEach((attribute) => {
                if (!selection.hasAttribute(attribute)) return;
                const references = selection.getAttribute(attribute).split(/\s+/).map((reference) =>
                    deleteXmlRangeReference(reference, axis, deleteAt, true));
                selection.setAttribute(attribute, references.filter(Boolean).join(' '));
            });
        });
        ['autoFilter', 'conditionalFormatting', 'dataValidation'].forEach((elementName) => {
            Array.from(sheetDocument.getElementsByTagNameNS(ns, elementName)).forEach((element) => {
                const attribute = element.hasAttribute('sqref') ? 'sqref' : 'ref';
                if (!element.hasAttribute(attribute)) return;
                const references = element.getAttribute(attribute).split(/\s+/).map((reference) =>
                    deleteXmlRangeReference(reference, axis, deleteAt, false));
                const validReferences = references.filter(Boolean);
                if (validReferences.length === 0) element.remove();
                else element.setAttribute(attribute, validReferences.join(' '));
            });
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'f')).forEach((formula) => {
            if (!formula.hasAttribute('ref')) return;
            const reference = deleteXmlRangeReference(formula.getAttribute('ref'), axis, deleteAt, false);
            if (reference) formula.setAttribute('ref', reference);
            else formula.removeAttribute('ref');
        });
        if (axis === 'r') {
            Array.from(sheetDocument.getElementsByTagNameNS(ns, 'rowBreaks')).forEach((breaks) => {
                Array.from(breaks.getElementsByTagNameNS(ns, 'brk')).forEach((breakElement) => {
                    const id = Number(breakElement.getAttribute('id'));
                    if (id === deleteAt + 1) breakElement.remove();
                    else if (id > deleteAt + 1) breakElement.setAttribute('id', String(id - 1));
                });
            });
        } else {
            Array.from(sheetDocument.getElementsByTagNameNS(ns, 'row')).forEach((row) => {
                const spans = row.getAttribute('spans');
                if (!spans) return;
                const [start, end] = spans.split(':').map(Number);
                if (start > deleteAt + 1) {
                    row.setAttribute('spans', (start - 1) + ':' + (end - 1));
                } else if (end >= deleteAt + 1) {
                    if (start === deleteAt + 1 && end === deleteAt + 1) {
                        row.removeAttribute('spans');
                    } else {
                        row.setAttribute('spans', start + ':' + (end - 1));
                    }
                }
            });
        }
        [
            ['mergeCells', 'mergeCell'],
            ['dataValidations', 'dataValidation'],
            ['rowBreaks', 'brk']
        ].forEach(([containerName, childName]) => {
            const container = sheetDocument.getElementsByTagNameNS(ns, containerName)[0];
            if (!container) return;
            const count = Array.from(container.children).filter((child) =>
                child.namespaceURI === ns && child.localName === childName).length;
            if (count === 0) container.remove();
            else {
                container.setAttribute('count', String(count));
                if (containerName === 'rowBreaks') {
                    container.setAttribute('manualBreakCount', String(count));
                }
            }
        });
    }

    function deleteXmlRow(sheetDocument, deleteAt) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const sheetData = sheetDocument.getElementsByTagNameNS(ns, 'sheetData')[0];
        const rowNumber = deleteAt + 1;
        Array.from(sheetData.getElementsByTagNameNS(ns, 'row')).forEach((row) => {
            const currentRow = Number(row.getAttribute('r'));
            if (currentRow === rowNumber) {
                row.remove();
                return;
            }
            if (currentRow > rowNumber) row.setAttribute('r', String(currentRow - 1));
        });
        Array.from(sheetDocument.getElementsByTagNameNS(ns, 'c')).forEach((cell) => {
            if (!cell.hasAttribute('r')) return;
            cell.setAttribute('r', deleteCellAddress(cell.getAttribute('r'), 'r', deleteAt));
        });
        deleteXmlWorksheetReferences(sheetDocument, 'r', deleteAt);
    }

    function deleteXmlColumn(sheetDocument, deleteAt) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const sheetData = sheetDocument.getElementsByTagNameNS(ns, 'sheetData')[0];
        const columnNumber = deleteAt + 1;
        Array.from(sheetData.getElementsByTagNameNS(ns, 'row')).forEach((row) => {
            Array.from(row.getElementsByTagNameNS(ns, 'c')).forEach((cell) => {
                const cellColumn = XLSX.utils.decode_cell(cell.getAttribute('r')).c;
                if (cellColumn === deleteAt) cell.remove();
                else if (cellColumn > deleteAt) {
                    cell.setAttribute('r', deleteCellAddress(cell.getAttribute('r'), 'c', deleteAt));
                }
            });
        });
        const columnsElement = sheetDocument.getElementsByTagNameNS(ns, 'cols')[0];
        if (columnsElement) {
            Array.from(columnsElement.getElementsByTagNameNS(ns, 'col')).forEach((column) => {
                const min = Number(column.getAttribute('min'));
                const max = Number(column.getAttribute('max'));
                if (min === columnNumber && max === columnNumber) {
                    column.remove();
                } else if (min > columnNumber) {
                    column.setAttribute('min', String(min - 1));
                    column.setAttribute('max', String(max - 1));
                } else if (max >= columnNumber) {
                    column.setAttribute('max', String(max - 1));
                }
            });
            if (!columnsElement.children.length) columnsElement.remove();
        }
        deleteXmlWorksheetReferences(sheetDocument, 'c', deleteAt);
    }

    function setXmlRowHeight(sheetDocument, rowIndex, height) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const sheetData = sheetDocument.getElementsByTagNameNS(ns, 'sheetData')[0];
        let row = Array.from(sheetData.getElementsByTagNameNS(ns, 'row'))
            .find((item) => Number(item.getAttribute('r')) === rowIndex + 1);
        if (!row) {
            row = sheetDocument.createElementNS(ns, 'row');
            row.setAttribute('r', String(rowIndex + 1));
            const nextRow = Array.from(sheetData.getElementsByTagNameNS(ns, 'row'))
                .find((item) => Number(item.getAttribute('r')) > rowIndex + 1);
            sheetData.insertBefore(row, nextRow || null);
        }
        row.setAttribute('ht', String(height * 0.75));
        row.setAttribute('customHeight', '1');
    }

    function syncXmlWorksheetMerges(sheetDocument, sheet) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const mergeContainer = sheetDocument.getElementsByTagNameNS(ns, 'mergeCells')[0];
        const merges = Array.isArray(sheet['!merges']) ? sheet['!merges'] : [];
        if (merges.length === 0) {
            if (mergeContainer) mergeContainer.remove();
            return;
        }
        if (!mergeContainer) throw new Error('The worksheet is missing its merged-cell definitions.');
        while (mergeContainer.firstChild) mergeContainer.removeChild(mergeContainer.firstChild);
        merges.forEach((range) => {
            const mergeCell = sheetDocument.createElementNS(ns, 'mergeCell');
            mergeCell.setAttribute('ref', XLSX.utils.encode_range(range));
            mergeContainer.appendChild(mergeCell);
        });
        mergeContainer.setAttribute('count', String(merges.length));
    }

    function setXmlColumnWidth(sheetDocument, columnIndex, width) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const sheetData = sheetDocument.getElementsByTagNameNS(ns, 'sheetData')[0];
        const sheetFormat = sheetDocument.getElementsByTagNameNS(ns, 'sheetFormatPr')[0];
        let columns = sheetDocument.getElementsByTagNameNS(ns, 'cols')[0];
        if (!columns) {
            columns = sheetDocument.createElementNS(ns, 'cols');
            sheetData.parentNode.insertBefore(columns, sheetFormat ? sheetFormat.nextSibling : sheetData);
        }
        const target = columnIndex + 1;
        const existing = Array.from(columns.getElementsByTagNameNS(ns, 'col'));
        const matching = existing.find((column) => Number(column.getAttribute('min')) <= target &&
            Number(column.getAttribute('max')) >= target);
        const rewritten = [];
        existing.forEach((column) => {
            const min = Number(column.getAttribute('min'));
            const max = Number(column.getAttribute('max'));
            if (column !== matching) {
                rewritten.push(column.cloneNode(false));
                return;
            }
            if (min < target) {
                const before = column.cloneNode(false);
                before.setAttribute('min', String(min));
                before.setAttribute('max', String(target - 1));
                rewritten.push(before);
            }
            const resized = column.cloneNode(false);
            resized.setAttribute('min', String(target));
            resized.setAttribute('max', String(target));
            resized.setAttribute('width', String(Math.max(0, (width - 5) / 7)));
            resized.setAttribute('customWidth', '1');
            rewritten.push(resized);
            if (max > target) {
                const after = column.cloneNode(false);
                after.setAttribute('min', String(target + 1));
                after.setAttribute('max', String(max));
                rewritten.push(after);
            }
        });
        if (!matching) {
            const newColumn = sheetDocument.createElementNS(ns, 'col');
            newColumn.setAttribute('min', String(target));
            newColumn.setAttribute('max', String(target));
            newColumn.setAttribute('width', String(Math.max(0, (width - 5) / 7)));
            newColumn.setAttribute('customWidth', '1');
            rewritten.push(newColumn);
        }
        rewritten.sort((left, right) => Number(left.getAttribute('min')) - Number(right.getAttribute('min')));
        while (columns.firstChild) columns.removeChild(columns.firstChild);
        rewritten.forEach((column) => columns.appendChild(column));
    }

    function shiftDocumentFormulaReferences(documents, targetSheet, axis, insertAt) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        documents.forEach((document, formulaSheet) => {
            Array.from(document.getElementsByTagNameNS(ns, 'f')).forEach((formula) => {
                formula.textContent = shiftFormulaReferences(
                    formula.textContent, targetSheet, axis, insertAt, formulaSheet
                );
                if (formulaSheet.toLowerCase() === targetSheet.toLowerCase() && formula.hasAttribute('ref')) {
                    formula.setAttribute('ref', shiftXmlRange(formula.getAttribute('ref'), axis, insertAt));
                }
            });
        });
    }

    function shiftTableDocumentFormulaReferences(documents, targetSheet, operation) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        documents.forEach((document, formulaSheet) => {
            Array.from(document.getElementsByTagNameNS(ns, 'f')).forEach((formula) => {
                formula.textContent = shiftTableFormulaReferences(
                    formula.textContent,
                    targetSheet,
                    operation.index,
                    operation.tableEndRow,
                    operation.startColumn,
                    operation.endColumn,
                    formulaSheet
                );
                if (formula.hasAttribute('ref')) {
                    formula.setAttribute('ref', shiftTableFormulaReferences(
                        formula.getAttribute('ref'),
                        targetSheet,
                        operation.index,
                        operation.tableEndRow,
                        operation.startColumn,
                        operation.endColumn,
                        formulaSheet
                    ));
                }
            });
        });
    }

    function deleteDocumentFormulaReferences(documents, targetSheet, axis, deleteAt) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        documents.forEach((document, formulaSheet) => {
            ['f', 'formula'].forEach((elementName) => {
                Array.from(document.getElementsByTagNameNS(ns, elementName)).forEach((formula) => {
                    formula.textContent = deleteFormulaReferences(
                        formula.textContent, targetSheet, axis, deleteAt, formulaSheet
                    );
                });
            });
        });
    }

    function shiftDefinedNameReferences(workbookDocument, sheetElements, targetSheet, axis, insertAt) {
        const sheetIndex = sheetElements.findIndex((sheet) => sheet.getAttribute('name') === targetSheet);
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        Array.from(workbookDocument.getElementsByTagNameNS(ns, 'definedName')).forEach((definedName) => {
            const localSheetIndex = Number(definedName.getAttribute('localSheetId'));
            const formulaSheet = definedName.hasAttribute('localSheetId') && localSheetIndex === sheetIndex
                ? targetSheet
                : '';
            definedName.textContent = shiftFormulaReferences(
                definedName.textContent, targetSheet, axis, insertAt, formulaSheet
            );
        });
    }

    function shiftTableDefinedNameReferences(workbookDocument, sheetElements, targetSheet, operation) {
        const sheetIndex = sheetElements.findIndex((sheet) => sheet.getAttribute('name') === targetSheet);
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        Array.from(workbookDocument.getElementsByTagNameNS(ns, 'definedName')).forEach((definedName) => {
            const localSheetIndex = Number(definedName.getAttribute('localSheetId'));
            const formulaSheet = definedName.hasAttribute('localSheetId') && localSheetIndex === sheetIndex
                ? targetSheet
                : '';
            definedName.textContent = shiftTableFormulaReferences(
                definedName.textContent,
                targetSheet,
                operation.index,
                operation.tableEndRow,
                operation.startColumn,
                operation.endColumn,
                formulaSheet
            );
        });
    }

    function deleteDefinedNameReferences(workbookDocument, sheetElements, targetSheet, axis, deleteAt) {
        const sheetIndex = sheetElements.findIndex((sheet) => sheet.getAttribute('name') === targetSheet);
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        Array.from(workbookDocument.getElementsByTagNameNS(ns, 'definedName')).forEach((definedName) => {
            const localSheetIndex = Number(definedName.getAttribute('localSheetId'));
            const formulaSheet = definedName.hasAttribute('localSheetId') && localSheetIndex === sheetIndex
                ? targetSheet
                : '';
            definedName.textContent = deleteFormulaReferences(
                definedName.textContent, targetSheet, axis, deleteAt, formulaSheet
            );
        });
    }

    async function updateDrawingLayout(zip, sheetPath, operations) {
        const pathParts = sheetPath.split('/');
        const sheetFile = pathParts.pop();
        const sheetDirectory = pathParts.join('/');
        const relationships = zip.file(sheetDirectory + '/_rels/' + sheetFile + '.rels');
        if (!relationships) return;
        const relationshipsDocument = parseXml(await relationships.async('string'), 'worksheet drawing references');
        const relationship = Array.from(relationshipsDocument.getElementsByTagNameNS(
            packageRelationshipNamespace, 'Relationship'
        )).find((item) => item.getAttribute('Type').endsWith('/drawing'));
        if (!relationship) return;
        const drawingPath = resolveZipPath(sheetDirectory, relationship.getAttribute('Target'));
        const drawingEntry = zip.file(drawingPath);
        if (!drawingEntry) throw new Error('Unable to update workbook drawing positions.');
        const drawingDocument = parseXml(await drawingEntry.async('string'), 'workbook drawing positions');
        const anchors = [
            ...Array.from(drawingDocument.getElementsByTagNameNS(drawingNamespace, 'twoCellAnchor')),
            ...Array.from(drawingDocument.getElementsByTagNameNS(drawingNamespace, 'oneCellAnchor'))
        ];
        anchors.forEach((anchor) => {
            const from = drawingMarker(anchor, 'from');
            const to = drawingMarker(anchor, 'to');
            let removeAnchor = false;
            operations.forEach((operation) => {
                if (operation.type === 'insertTable') {
                    ['from', 'to'].forEach((name) => {
                        const marker = Array.from(anchor.children).find((child) =>
                            child.namespaceURI === drawingNamespace && child.localName === name);
                        if (!marker) return;
                        const row = Array.from(marker.children).find((child) => child.localName === 'row');
                        const column = Array.from(marker.children).find((child) => child.localName === 'col');
                        if (!row || !column) return;
                        const rowIndex = Number(row.textContent);
                        const columnIndex = Number(column.textContent);
                        if (rowIndex >= operation.at && rowIndex <= operation.tableEndRow &&
                            columnIndex >= operation.startColumn && columnIndex <= operation.endColumn) {
                            row.textContent = String(rowIndex + 1);
                        }
                    });
                    return;
                }
                const markerName = operation.axis === 'r' ? 'row' : 'col';
                const fromMarker = Array.from(anchor.children).find((child) =>
                    child.namespaceURI === drawingNamespace && child.localName === 'from');
                const fromCoordinate = fromMarker && Array.from(fromMarker.children).find((child) =>
                    child.localName === markerName);
                if (operation.type === 'delete' && fromCoordinate &&
                    Number(fromCoordinate.textContent) === operation.at) {
                    removeAnchor = true;
                }
                ['from', 'to'].forEach((name) => {
                    const marker = Array.from(anchor.children).find((child) =>
                        child.namespaceURI === drawingNamespace && child.localName === name);
                    const coordinate = marker && Array.from(marker.children).find((child) =>
                        child.localName === markerName);
                    if (!coordinate) return;
                    const value = Number(coordinate.textContent);
                    if (operation.type === 'delete') {
                        if (value > operation.at) coordinate.textContent = String(value - 1);
                    } else if (value >= operation.at) {
                        coordinate.textContent = String(value + 1);
                    }
                });
            });
            if (removeAnchor) anchor.remove();
        });
        zip.file(drawingPath, new XMLSerializer().serializeToString(drawingDocument));
    }

    function clearXmlFormulaCache(sheetDocument, address) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        const cell = Array.from(sheetDocument.getElementsByTagNameNS(ns, 'c'))
            .find((item) => item.getAttribute('r') === address);
        if (!cell || !Array.from(cell.childNodes).some((node) => node.namespaceURI === ns && node.localName === 'f')) {
            throw new Error('Unable to locate formula cell "' + address + '" for export.');
        }
        const cachedValue = Array.from(cell.childNodes)
            .find((node) => node.namespaceURI === ns && node.localName === 'v');
        if (cachedValue) {
            cachedValue.textContent = '';
        } else {
            cell.appendChild(sheetDocument.createElementNS(ns, 'v'));
        }
    }

    function enableFullRecalculation(workbookDocument) {
        const ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        let calculation = workbookDocument.getElementsByTagNameNS(ns, 'calcPr')[0];
        if (!calculation) {
            const anchor = workbookDocument.getElementsByTagNameNS(ns, 'definedNames')[0] ||
                workbookDocument.getElementsByTagNameNS(ns, 'sheets')[0];
            if (!anchor || !anchor.parentNode) throw new Error('Unable to configure Excel formula recalculation.');
            calculation = workbookDocument.createElementNS(ns, 'calcPr');
            anchor.parentNode.insertBefore(calculation, anchor.nextSibling);
        }
        calculation.setAttribute('calcMode', 'auto');
        calculation.setAttribute('fullCalcOnLoad', '1');
        calculation.setAttribute('forceFullCalc', '1');
    }

    async function removeCalculationChain(zip, relationshipsDocument) {
        const relationshipNamespace = 'http://schemas.openxmlformats.org/package/2006/relationships';
        const relationship = Array.from(relationshipsDocument.getElementsByTagNameNS(
            relationshipNamespace, 'Relationship'
        )).find((item) => item.getAttribute('Type').endsWith('/calcChain'));
        if (!relationship) return;

        const chainPath = resolveZipPath('xl', relationship.getAttribute('Target'));
        if (!zip.file(chainPath)) throw new Error('Unable to update the workbook calculation chain.');
        zip.remove(chainPath);
        relationship.remove();
        zip.file('xl/_rels/workbook.xml.rels', new XMLSerializer().serializeToString(relationshipsDocument));

        const contentTypesEntry = zip.file('[Content_Types].xml');
        if (!contentTypesEntry) throw new Error('Unable to update the workbook content types.');
        const contentTypesDocument = parseXml(await contentTypesEntry.async('string'), 'workbook content types');
        const contentTypeNamespace = 'http://schemas.openxmlformats.org/package/2006/content-types';
        Array.from(contentTypesDocument.getElementsByTagNameNS(contentTypeNamespace, 'Override'))
            .filter((override) => override.getAttribute('PartName') === '/' + chainPath)
            .forEach((override) => override.remove());
        zip.file('[Content_Types].xml', new XMLSerializer().serializeToString(contentTypesDocument));
    }

    function setWorksheetTabSelection(sheetDocument, selected) {
        Array.from(sheetDocument.getElementsByTagNameNS(spreadsheetNamespace, 'sheetView')).forEach((view) => {
            if (selected) view.setAttribute('tabSelected', '1');
            else view.removeAttribute('tabSelected');
        });
    }

    async function exportWorkbook() {
        collectCurrentCells();
        setBusy(true);
        clearAlert(editorAlert);
        try {
            const zip = await JSZip.loadAsync(state.sourceBuffer);
            const stylesEntry = zip.file('xl/styles.xml');
            if (!stylesEntry) throw new Error('The workbook does not contain cell formatting data.');
            const stylesDocument = parseXml(await stylesEntry.async('string'), 'workbook styles');
            const themeEntry = zip.file('xl/theme/theme1.xml');
            const themeColors = themeEntry
                ? getThemeColors(parseXml(await themeEntry.async('string'), 'workbook theme'))
                : [];
            removeAnnualBudgetSolidFills(stylesDocument);
            const unfilledExportStyleIds = new Map();
            const workbookXml = await zip.file('xl/workbook.xml').async('string');
            const relationshipsXml = await zip.file('xl/_rels/workbook.xml.rels').async('string');
            const workbookDocument = parseXml(workbookXml, 'workbook sheet references');
            const relationshipsDocument = parseXml(relationshipsXml, 'workbook relationships');
            enableFullRecalculation(workbookDocument);
            await removeCalculationChain(zip, relationshipsDocument);
            const sheetPaths = getSheetPathMap(workbookDocument, relationshipsDocument);
            const sheetElements = Array.from(workbookDocument.getElementsByTagNameNS(spreadsheetNamespace, 'sheet'));
            const firstVisibleIndex = sheetElements.findIndex((sheetElement) =>
                state.visibleSheets.includes(sheetElement.getAttribute('name')));
            if (firstVisibleIndex < 0) throw new Error('Unable to locate the selected workbook sheets for export.');
            const firstVisibleSheet = sheetElements[firstVisibleIndex].getAttribute('name');
            const workbookViews = workbookDocument.getElementsByTagNameNS(spreadsheetNamespace, 'workbookView');
            Array.from(workbookViews).forEach((view) => view.setAttribute('activeTab', String(firstVisibleIndex)));
            sheetElements.forEach((sheetElement) => {
                const name = sheetElement.getAttribute('name');
                if (state.visibleSheets.includes(name)) sheetElement.removeAttribute('state');
                else sheetElement.setAttribute('state', 'hidden');
                const path = sheetPaths.get(name);
                if (!path) throw new Error('Unable to locate worksheet "' + name + '" in the Excel file.');
            });

            const worksheetDocuments = new Map();
            for (const [sheetName, path] of sheetPaths.entries()) {
                const entry = zip.file(path);
                if (!entry) throw new Error('Unable to locate worksheet "' + sheetName + '" for export.');
                const sheetDocument = parseXml(await entry.async('string'), 'worksheet "' + sheetName + '"');
                worksheetDocuments.set(sheetName, sheetDocument);
            }

            Object.keys(state.edits).forEach((key) => {
                const parts = splitCellKey(key);
                if (!worksheetDocuments.has(parts.sheetName)) {
                    throw new Error('Unable to locate worksheet "' + parts.sheetName + '" for export.');
                }
            });
            state.formulaCacheClears.forEach((key) => {
                const parts = splitCellKey(key);
                if (!worksheetDocuments.has(parts.sheetName)) {
                    throw new Error('Unable to locate worksheet "' + parts.sheetName + '" for export.');
                }
            });

            for (const sheetName of state.visibleSheets) {
                const layout = state.layoutChanges[sheetName] || {
                    rows: [], columns: [], rowOperations: [], columnOperations: [],
                    rowHeights: {}, columnWidths: {}
                };
                const sheetDocument = worksheetDocuments.get(sheetName);
                const operations = [];
                const rowOperations = Array.isArray(layout.rowOperations)
                    ? layout.rowOperations
                    : layout.rows.map((index) => ({ type: 'insert', index }));
                const columnOperations = Array.isArray(layout.columnOperations)
                    ? layout.columnOperations
                    : layout.columns.map((index) => ({ type: 'insert', index }));
                rowOperations.forEach((operation) => {
                    const index = Number(operation.index);
                    if (operation.type === 'delete') {
                        deleteDocumentFormulaReferences(worksheetDocuments, sheetName, 'r', index);
                        deleteDefinedNameReferences(workbookDocument, sheetElements, sheetName, 'r', index);
                        deleteXmlRow(sheetDocument, index);
                        operations.push({ axis: 'r', type: 'delete', at: index });
                    } else if (operation.type === 'insertTable') {
                        const tableOperation = Object.assign({}, operation, { index, sheetName });
                        shiftTableDocumentFormulaReferences(worksheetDocuments, sheetName, tableOperation);
                        shiftTableDefinedNameReferences(
                            workbookDocument, sheetElements, sheetName, tableOperation
                        );
                        insertXmlTableRow(
                            sheetDocument, tableOperation, stylesDocument, unfilledExportStyleIds
                        );
                        operations.push({
                            axis: 'r',
                            type: 'insertTable',
                            at: index,
                            tableEndRow: Number(operation.tableEndRow),
                            startColumn: Number(operation.startColumn),
                            endColumn: Number(operation.endColumn)
                        });
                    } else {
                        shiftDocumentFormulaReferences(worksheetDocuments, sheetName, 'r', index);
                        shiftDefinedNameReferences(workbookDocument, sheetElements, sheetName, 'r', index);
                        if (operation.spacer) insertXmlSpacerRow(sheetDocument, index);
                        else {
                            insertXmlRow(
                                sheetDocument, index, operation.templateIndex,
                                stylesDocument, unfilledExportStyleIds
                            );
                        }
                        operations.push({ axis: 'r', type: 'insert', at: index });
                    }
                });
                columnOperations.forEach((operation) => {
                    const index = Number(operation.index);
                    if (operation.type === 'delete') {
                        deleteDocumentFormulaReferences(worksheetDocuments, sheetName, 'c', index);
                        deleteDefinedNameReferences(workbookDocument, sheetElements, sheetName, 'c', index);
                        deleteXmlColumn(sheetDocument, index);
                        operations.push({ axis: 'c', type: 'delete', at: index });
                    } else {
                        shiftDocumentFormulaReferences(worksheetDocuments, sheetName, 'c', index);
                        shiftDefinedNameReferences(workbookDocument, sheetElements, sheetName, 'c', index);
                        insertXmlColumn(
                            sheetDocument, index, stylesDocument, unfilledExportStyleIds
                        );
                        operations.push({ axis: 'c', type: 'insert', at: index });
                    }
                });
                syncXmlWorksheetMerges(sheetDocument, state.workbook.Sheets[sheetName]);
                Object.keys(layout.rowHeights).forEach((row) => {
                    setXmlRowHeight(sheetDocument, Number(row), Number(layout.rowHeights[row]));
                });
                Object.keys(layout.columnWidths).forEach((column) => {
                    setXmlColumnWidth(sheetDocument, Number(column), Number(layout.columnWidths[column]));
                });

                if (operations.length > 0) {
                    await updateDrawingLayout(zip, sheetPaths.get(sheetName), operations);
                }
            }

            Object.keys(state.edits).forEach((key) => {
                const parts = splitCellKey(key);
                const styleMap = state.cellStyleIds[parts.sheetName] || {};
                const hasStyle = Object.prototype.hasOwnProperty.call(styleMap, parts.address);
                const styleId = hasStyle
                    ? getExportStyleId(styleMap[parts.address], stylesDocument, unfilledExportStyleIds)
                    : undefined;
                setXmlCell(
                    worksheetDocuments.get(parts.sheetName),
                    parts.address,
                    state.edits[key],
                    styleId
                );
            });
            state.formulaCacheClears.forEach((key) => {
                const parts = splitCellKey(key);
                clearXmlFormulaCache(worksheetDocuments.get(parts.sheetName), parts.address);
            });

            worksheetDocuments.forEach((sheetDocument, sheetName) => {
                setWorksheetTabSelection(sheetDocument, sheetName === firstVisibleSheet);
                zip.file(sheetPaths.get(sheetName), new XMLSerializer().serializeToString(sheetDocument));
            });
            zip.file('xl/styles.xml', new XMLSerializer().serializeToString(stylesDocument));
            zip.file('xl/workbook.xml', new XMLSerializer().serializeToString(workbookDocument));

            const blob = await zip.generateAsync({
                type: 'blob',
                mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                compression: 'DEFLATE',
                compressionOptions: { level: 6 }
            });
            const link = document.createElement('a');
            const objectUrl = URL.createObjectURL(blob);
            link.href = objectUrl;
            link.download = config.templates[state.formKey].file.replace(/-\d{4}\.xlsx$/i, '-' + config.workbookYear + '.xlsx');
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
            showAlert(editorAlert, 'Excel workbook exported with the original workbook layout preserved.', false);
        } catch (error) {
            showAlert(editorAlert, error.message || 'Unable to export the Excel workbook.', true);
        } finally {
            setBusy(false);
        }
    }

    function applySavedLayout(sheetName, savedLayout) {
        const rowOperations = Array.isArray(savedLayout.rowOperations) && savedLayout.rowOperations.length > 0
            ? savedLayout.rowOperations.slice()
            : (Array.isArray(savedLayout.rows) ? savedLayout.rows : [])
                .map((index) => ({ type: 'insert', index }));
        const columnOperations = Array.isArray(savedLayout.columnOperations) && savedLayout.columnOperations.length > 0
            ? savedLayout.columnOperations.slice()
            : (Array.isArray(savedLayout.columns) ? savedLayout.columns : [])
                .map((index) => ({ type: 'insert', index }));
        const layout = {
            rowHeights: Object.assign({}, savedLayout.rowHeights || {}),
            columnWidths: Object.assign({}, savedLayout.columnWidths || {})
        };
        state.layoutChanges[sheetName] = {
            rows: [],
            columns: [],
            rowOperations: [],
            columnOperations: [],
            rowHeights: {},
            columnWidths: {}
        };
        const replayedRowOperations = [];
        rowOperations.forEach((operation) => {
            if (operation.type === 'delete') {
                deleteSheetRow(sheetName, Number(operation.index), false);
                replayedRowOperations.push(operation);
                return;
            }
            if (operation.spacer) {
                insertSheetSpacerRow(sheetName, Number(operation.index), false, operation.templateIndex);
                replayedRowOperations.push(operation);
                return;
            }
            if (operation.type === 'insertTable') {
                insertTableRow(sheetName, operation, false);
                replayedRowOperations.push(operation);
                return;
            }
            const sheet = state.workbook.Sheets[sheetName];
            const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
            const preferredRow = Math.max(range.s.r, Math.min(range.e.r, Number(operation.index) - 1));
            const templateIndex = Number.isInteger(operation.templateIndex)
                ? operation.templateIndex
                : findStyledTemplateRow(sheetName, range, Number(operation.index), preferredRow);
            insertSheetRow(sheetName, Number(operation.index), false, templateIndex);
            replayedRowOperations.push(Object.assign({}, operation, { templateIndex }));
            if (Number.isInteger(operation.copyMergeStart) && Array.isArray(operation.copyMerges)) {
                addAnnualTableCopyMerges(
                    sheetName,
                    operation.copyMergeStart,
                    operation.copyMerges
                );
            }
        });
        columnOperations.forEach((operation) => {
            if (operation.type === 'delete') deleteSheetColumn(sheetName, Number(operation.index), false);
            else insertSheetColumn(sheetName, Number(operation.index), false);
        });
        state.layoutChanges[sheetName].rowOperations = replayedRowOperations;
        state.layoutChanges[sheetName].columnOperations = columnOperations;
        Object.keys(layout.rowHeights).forEach((row) => {
            setRowHeight(sheetName, Number(row), Number(layout.rowHeights[row]));
        });
        Object.keys(layout.columnWidths).forEach((column) => {
            setColumnWidth(sheetName, Number(column), Number(layout.columnWidths[column]));
        });
    }

    const annualTableCopyMarker = 'annual-table-copy-v1';

    function addAnnualTableCopyMerges(sheetName, copyStart, merges) {
        const sheet = state.workbook.Sheets[sheetName];
        merges.forEach((merge) => {
            sheet['!merges'].push({
                s: { r: copyStart + merge.startRow, c: merge.startColumn },
                e: { r: copyStart + merge.endRow, c: merge.endColumn }
            });
        });
    }

    function findLastRowWithText(sheet, expectedText) {
        const expected = String(expectedText).trim().toLowerCase();
        let lastRow = -1;
        Object.keys(sheet).forEach((address) => {
            if (!/^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address)) return;
            if (getCellValue(sheet[address]).trim().toLowerCase() !== expected) return;
            lastRow = Math.max(lastRow, XLSX.utils.decode_cell(address).r);
        });
        return lastRow;
    }

    function getRowAfterLayout(sheetName, templateRow) {
        let rowIndex = templateRow - 1;
        getSheetLayout(sheetName).rowOperations.forEach((operation) => {
            const operationIndex = Number(operation.index);
            if (operation.type === 'delete') {
                if (operationIndex < rowIndex) rowIndex--;
                return;
            }
            if (operation.type === 'insertTable') {
                const tableEndRow = Number(operation.tableEndRow);
                if (operationIndex <= rowIndex && rowIndex <= tableEndRow) rowIndex++;
                return;
            }
            if (operationIndex <= rowIndex) rowIndex++;
        });
        return rowIndex;
    }

    function getAnnualTableCopyRowCount(template, sheetName) {
        return (Array.isArray(template.tableCopies) ? template.tableCopies : [])
            .filter((rule) => rule && rule.sheet === sheetName)
            .reduce((total, rule) => {
                if (!Number.isInteger(rule.sourceStartRow) || !Number.isInteger(rule.sourceEndRow) ||
                    !Number.isInteger(rule.copies) || rule.sourceStartRow < 1 ||
                    rule.sourceEndRow < rule.sourceStartRow || rule.copies < 0 ||
                    !Number.isInteger(rule.gapRows) || rule.gapRows < 0) {
                    return total;
                }
                return total + (
                    rule.sourceEndRow - rule.sourceStartRow + 1 + rule.gapRows
                ) * rule.copies;
            }, 0);
    }

    function canAddAnnualTable(formKey, page) {
        const template = config.templates[formKey];
        if (config.readOnly || !state.workbook || !template || !page ||
            !Array.isArray(template.tableCopies)) return false;
        const rule = template.tableCopies.find((item) => item && item.sheet === page.sheet &&
            (!item.pageLabel || item.pageLabel === page.label));
        if (!rule) return false;
        const sourceRowCount = rule.sourceEndRow - rule.sourceStartRow + 1;
        const currentOperationCount = state.layoutChanges[page.sheet] &&
            Array.isArray(state.layoutChanges[page.sheet].rowOperations)
            ? state.layoutChanges[page.sheet].rowOperations.length
            : 0;
        return Number.isInteger(sourceRowCount) && Number.isInteger(rule.gapRows) &&
            currentOperationCount + sourceRowCount + rule.gapRows <= 1000;
    }

    function updateAddTableButton(busy) {
        if (addTableButton) {
            const template = config.templates[state.formKey];
            const page = state.visiblePages[state.currentPageIndex];
            const hasMatchingRule = template && Array.isArray(template.tableCopies) &&
                page && template.tableCopies.some((rule) => rule && rule.sheet === page.sheet &&
                    (!rule.pageLabel || rule.pageLabel === page.label));
            const canAdd = canAddAnnualTable(state.formKey, page);
            addTableButton.disabled = Boolean(busy) || !canAdd;
            addTableButton.title = !busy && hasMatchingRule && !canAdd
                ? 'This worksheet has reached the 1000-operation save limit.'
                : '';
        }
    }

    function getLastAnnualTableCopyEndRow(sheetName, copyRuleId, includeLegacyCopies) {
        const blocks = [];
        let activeBlock = null;
        getSheetLayout(sheetName).rowOperations.forEach((operation) => {
            const index = Number(operation.index);
            if (!Number.isInteger(index)) return;
            if (operation.source === annualTableCopyMarker) {
                if (operation.copyStart) {
                    activeBlock = null;
                    blocks.forEach((block) => {
                        if (index <= block.start) {
                            block.start++;
                            block.end++;
                        } else if (index <= block.end) {
                            block.end++;
                        }
                    });
                    activeBlock = {
                        start: index,
                        end: index,
                        ruleId: operation.copyRuleId || null
                    };
                    blocks.push(activeBlock);
                    return;
                }
                if (!activeBlock) return;
                blocks.forEach((block) => {
                    if (block === activeBlock) {
                        block.end++;
                    } else if (index <= block.start) {
                        block.start++;
                        block.end++;
                    } else if (index <= block.end) {
                        block.end++;
                    }
                });
                return;
            }
            activeBlock = null;
            if (operation.type === 'delete') {
                blocks.forEach((block) => {
                    if (index < block.start) {
                        block.start--;
                        block.end--;
                    } else if (index <= block.end) {
                        block.end--;
                    }
                });
                return;
            }
            if (operation.type === 'insertTable') {
                const tableStart = Number(operation.tableStartRow);
                const tableEnd = Number(operation.tableEndRow);
                blocks.forEach((block) => {
                    if (!Number.isInteger(tableStart) || !Number.isInteger(tableEnd) ||
                        tableStart > block.end || tableEnd < block.start) return;
                    if (index <= block.start) {
                        block.start++;
                        block.end++;
                    } else if (index <= block.end + 1) {
                        block.end++;
                    }
                });
                return;
            }
            blocks.forEach((block) => {
                if (index <= block.start) {
                    block.start++;
                    block.end++;
                } else if (index <= block.end ||
                    (index === block.end + 1 && !operation.spacer)) {
                    block.end++;
                }
            });
        });
        const matchingBlocks = blocks.filter((block) => block.ruleId === copyRuleId ||
            (includeLegacyCopies && block.ruleId === null));
        return matchingBlocks.length ? matchingBlocks[matchingBlocks.length - 1].end : null;
    }

    function syncAnnualTablePageRanges(sheetName) {
        state.visiblePages.forEach((page) => {
            if (page.sheet !== sheetName || !Number.isInteger(page.templateStartRow) ||
                !Number.isInteger(page.templateEndRow)) return;
            page.startRow = getRowAfterLayout(sheetName, page.templateStartRow) + 1;
            page.endRow = getRowAfterLayout(sheetName, page.templateEndRow) + 1;
        });
        const pageIndex = state.visiblePages.reduce((lastIndex, page, index) =>
            page.sheet === sheetName ? index : lastIndex, -1);
        if (pageIndex < 0 || !Number.isInteger(state.visiblePages[pageIndex].endRow)) return;
        const range = XLSX.utils.decode_range(state.workbook.Sheets[sheetName]['!ref'] || 'A1:A1');
        state.visiblePages[pageIndex].endRow = Math.max(
            state.visiblePages[pageIndex].endRow,
            range.e.r + 1
        );
    }

    function getRowAfterOperationLayout(sheetName, operationPosition) {
        const operations = getSheetLayout(sheetName).rowOperations;
        const startingOperation = operations[operationPosition];
        let rowIndex = Number(startingOperation && startingOperation.index);
        if (!Number.isInteger(rowIndex)) return -1;
        operations.slice(operationPosition + 1).forEach((operation) => {
            if (rowIndex < 0) return;
            const operationIndex = Number(operation.index);
            if (!Number.isInteger(operationIndex)) return;
            if (operation.type === 'delete') {
                if (operationIndex < rowIndex) rowIndex--;
                else if (operationIndex === rowIndex) rowIndex = -1;
                return;
            }
            if (operation.type === 'insertTable') {
                const tableEndRow = Number(operation.tableEndRow);
                if (operationIndex <= rowIndex && rowIndex <= tableEndRow) rowIndex++;
                return;
            }
            if (operationIndex <= rowIndex) rowIndex++;
        });
        return rowIndex;
    }

    function clearAnnualTableBodyCells(sheetName, startRow, rowCount, headerOffsets) {
        const sheet = state.workbook.Sheets[sheetName];
        if (!sheet || startRow < 0) return;
        const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
        const headers = new Set(headerOffsets);
        for (let rowOffset = 0; rowOffset < rowCount; rowOffset++) {
            if (headers.has(rowOffset)) continue;
            const row = startRow + rowOffset;
            for (let column = range.s.c; column <= range.e.c; column++) {
                clearSampleCell(
                    sheetName,
                    sheet,
                    XLSX.utils.encode_cell({ r: row, c: column })
                );
            }
        }
    }

    function clearAnnualTableBodies(formKey) {
        const template = config.templates[formKey];
        const rules = Array.isArray(template.tableCopies) ? template.tableCopies : [];
        const rulesById = new Map(rules.filter((rule) => rule && rule.id)
            .map((rule) => [rule.id, rule]));
        const legacyRule = rules.find((rule) => Number.isInteger(rule.legacyCopyRowCount));

        rules.forEach((rule) => {
            if (!Array.isArray(rule.headerRows)) return;
            const startRow = getRowAfterLayout(rule.sheet, rule.sourceStartRow);
            clearAnnualTableBodyCells(
                rule.sheet,
                startRow,
                rule.sourceEndRow - rule.sourceStartRow + 1,
                rule.headerRows.map((row) => row - rule.sourceStartRow)
            );
        });

        state.visibleSheets.forEach((sheetName) => {
            getSheetLayout(sheetName).rowOperations.forEach((operation, operationPosition) => {
                if (operation.source !== annualTableCopyMarker || !operation.copyStart) return;
                const rule = rulesById.get(operation.copyRuleId) || legacyRule;
                if (!rule || !Array.isArray(rule.headerRows) || rule.sheet !== sheetName) return;
                const rowCount = Number.isInteger(operation.copyRowCount)
                    ? operation.copyRowCount
                    : rule.legacyCopyRowCount;
                const startRow = getRowAfterOperationLayout(sheetName, operationPosition);
                clearAnnualTableBodyCells(
                    sheetName,
                    startRow,
                    rowCount,
                    rule.headerRows.map((row) => row - rule.sourceStartRow)
                );
            });
        });
    }

    function getAnnualTableCopies(formKey, addCopyRuleId) {
        const template = config.templates[formKey];
        const rules = Array.isArray(template.tableCopies) ? template.tableCopies : [];
        return rules.map((rule) => {
            const sheet = state.workbook.Sheets[rule.sheet];
            const layout = getSheetLayout(rule.sheet);
            const existingCopies = layout.rowOperations.filter((operation) =>
                operation.source === annualTableCopyMarker &&
                operation.copyStart === true &&
                (operation.copyRuleId === rule.id ||
                    (Number.isInteger(rule.legacyCopyRowCount) && !operation.copyRuleId))).length;
            const requestedCopies = rule.id === addCopyRuleId
                ? existingCopies + 1
                : Number(rule.copies);
            const copyCount = Math.max(0, requestedCopies - existingCopies);
            if (!sheet || !Number.isInteger(rule.sourceStartRow) || rule.sourceStartRow < 1 ||
                !Number.isInteger(rule.sourceEndRow) || rule.sourceEndRow < rule.sourceStartRow ||
                !Number.isInteger(rule.copies) || rule.copies < 1 ||
                !Number.isInteger(rule.gapRows) || rule.gapRows < 0 ||
                (!rule.insertAfterSource && (!Number.isInteger(rule.insertBeforeAnchorOffset) ||
                    rule.insertBeforeAnchorOffset < 0)) || copyCount === 0) {
                return null;
            }
            const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
            const sourceStart = getRowAfterLayout(rule.sheet, rule.sourceStartRow);
            const sourceEnd = getRowAfterLayout(rule.sheet, rule.sourceEndRow);
            const lastCopyEnd = existingCopies > 0
                ? getLastAnnualTableCopyEndRow(
                    rule.sheet,
                    rule.id,
                    Number.isInteger(rule.legacyCopyRowCount)
                )
                : null;
            if (rule.id === addCopyRuleId && existingCopies > 0 && lastCopyEnd === null) {
                throw new Error('Unable to locate the last matching table on worksheet "' + rule.sheet + '".');
            }
            const anchorRow = rule.insertAfterSource
                ? (lastCopyEnd === null ? sourceEnd + 1 : lastCopyEnd + 1)
                : findLastRowWithText(sheet, rule.insertBeforeText);
            const insertAt = rule.insertAfterSource
                ? anchorRow
                : anchorRow - rule.insertBeforeAnchorOffset;
            if (anchorRow < 0 || insertAt < range.s.r || insertAt > range.e.r + 1 ||
                sourceStart < range.s.r || sourceEnd > range.e.r || sourceStart > sourceEnd ||
                sourceEnd >= insertAt) {
                throw new Error('Unable to locate the annual table area for worksheet "' + rule.sheet + '".');
            }
            const sourceBlockMerges = (sheet['!merges'] || []).filter((merge) =>
                merge.s.r <= sourceEnd && merge.e.r >= sourceStart);
            if (sourceBlockMerges.some((merge) => merge.s.r < sourceStart || merge.e.r > sourceEnd)) {
                throw new Error('The annual table copy area splits a merged cell on worksheet "' + rule.sheet + '".');
            }
            const verticalMerges = sourceBlockMerges
                .filter((merge) => merge.s.r < merge.e.r)
                .map((merge) => ({
                    startRow: merge.s.r - sourceStart,
                    endRow: merge.e.r - sourceStart,
                    startColumn: merge.s.c,
                    endColumn: merge.e.c
                }));
            const sourceRows = [];
            for (let templateRow = rule.sourceStartRow; templateRow <= rule.sourceEndRow; templateRow++) {
                const sourceRow = getRowAfterLayout(rule.sheet, templateRow);
                const cells = [];
                Object.keys(sheet).forEach((address) => {
                    if (!/^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(address)) return;
                    const coordinate = XLSX.utils.decode_cell(address);
                    const cell = sheet[address];
                    if (coordinate.r !== sourceRow || !cell || cell.f ||
                        typeof cell.v !== 'string' || getCellValue(cell).trim() === '') return;
                    if (Array.isArray(rule.headerRows) && !rule.headerRows.includes(templateRow)) return;
                    cells.push([coordinate.c, getCellValue(cell)]);
                });
                const rowHeight = layout.rowHeights[String(sourceRow)];
                sourceRows.push({
                    rowIndex: sourceRow,
                    rowHeight: Number.isFinite(rowHeight) ? rowHeight : null,
                    cells
                });
            }
            return {
                ruleId: rule.id,
                sheetName: rule.sheet,
                insertAt,
                sourceRows,
                verticalMerges,
                copyCount,
                gapRows: rule.gapRows
            };
        }).filter(Boolean);
    }

    function applyAnnualTableCopies(copies) {
        copies.slice().sort((left, right) => left.sheetName.localeCompare(right.sheetName) ||
            right.insertAt - left.insertAt).forEach((copy) => {
            const layout = getSheetLayout(copy.sheetName);
            let insertAt = copy.insertAt;
            for (let copyIndex = 0; copyIndex < copy.copyCount; copyIndex++) {
                for (let gapIndex = 0; gapIndex < copy.gapRows; gapIndex++) {
                    insertSheetSpacerRow(copy.sheetName, insertAt, true);
                    insertAt++;
                }
                const copyStart = insertAt;
                copy.sourceRows.forEach((sourceRow, rowOffset) => {
                    insertSheetRow(copy.sheetName, insertAt, true, sourceRow.rowIndex);
                    const operation = layout.rowOperations[layout.rowOperations.length - 1];
                    operation.source = annualTableCopyMarker;
                    operation.copyStart = rowOffset === 0;
                    operation.copyRuleId = copy.ruleId;
                    if (rowOffset === 0) operation.copyRowCount = copy.sourceRows.length;
                    if (sourceRow.rowHeight !== null) {
                        layout.rowHeights[String(insertAt)] = sourceRow.rowHeight;
                    }
                    sourceRow.cells.forEach(([column, value]) => {
                        addOverride(
                            copy.sheetName,
                            XLSX.utils.encode_cell({ r: insertAt, c: column }),
                            value
                        );
                    });
                    insertAt++;
                });
                if (copy.verticalMerges.length > 0) {
                    const lastOperation = layout.rowOperations[layout.rowOperations.length - 1];
                    lastOperation.copyMergeStart = copyStart;
                    lastOperation.copyMerges = copy.verticalMerges;
                    addAnnualTableCopyMerges(copy.sheetName, copyStart, copy.verticalMerges);
                }
            }
        });
    }

    async function openWorkbook(formKey) {
        clearAlert(editorAlert);
        clearAlert(pageAlert);
        if (!editor || !editorTitle) return;
        editorTitle.textContent = config.templates[formKey].title;
        editor.classList.remove('hidden');
        editor.scrollIntoView({ behavior: 'smooth', block: 'start' });
        sheetContainer.innerHTML = '                <p class="p-8 text-sm text-slate-500">Loading workbook...</p>';
        try {
            const response = await fetch(
                config.basePath + 'docu/annual/' + encodeURIComponent(config.templates[formKey].file) + '?v=annual-table-copies-9'
            );
            if (!response.ok) throw new Error('Unable to load the annual workbook template.');
            state.sourceBuffer = await response.arrayBuffer();
            state.workbook = XLSX.read(state.sourceBuffer, { type: 'array', cellStyles: true });
            state.formKey = formKey;
            const template = config.templates[formKey];
            const requestedSheets = template.sheets;
            if (!Array.isArray(requestedSheets) || requestedSheets.length === 0 ||
                requestedSheets.some((sheetName) => !state.workbook.Sheets[sheetName])) {
                throw new Error('The selected workbook is missing one or more required sheets.');
            }
            const requestedPages = Array.isArray(template.pages)
                ? template.pages
                : requestedSheets.map((sheetName) => ({ sheet: sheetName, label: sheetName }));
            const invalidPage = requestedPages.some((page) => {
                if (!page || typeof page.sheet !== 'string' || !requestedSheets.includes(page.sheet) ||
                    !state.workbook.Sheets[page.sheet] ||
                    (page.startRow === undefined) !== (page.endRow === undefined)) {
                    return true;
                }
                if (page.startRow === undefined) return false;
                if (!Number.isInteger(page.startRow) || !Number.isInteger(page.endRow) ||
                    page.startRow < 1 || page.endRow < page.startRow) {
                    return true;
                }
                const pageRange = XLSX.utils.decode_range(state.workbook.Sheets[page.sheet]['!ref'] || 'A1:A1');
                return page.startRow - 1 < pageRange.s.r ||
                    page.endRow - 1 > pageRange.e.r + getAnnualTableCopyRowCount(template, page.sheet);
            });
            if (!Array.isArray(requestedPages) || requestedPages.length === 0 || invalidPage) {
                throw new Error('The selected workbook has an invalid page configuration.');
            }
            state.visibleSheets = requestedSheets.slice();
            state.visiblePages = requestedPages.map((page) => Object.assign({}, page, {
                templateStartRow: page.startRow,
                templateEndRow: page.endRow
            }));
            state.currentPageIndex = 0;
            state.edits = {};
            state.formulaCacheClears = new Set();
            state.unfilledStyleIds = {};
            state.unfilledStyleSources = {};
            state.imagesBySheet = {};
            state.originalValues = {};
            state.layoutChanges = {};
            state.selectedCell = null;
            const sourceZip = await JSZip.loadAsync(state.sourceBuffer);
            const workbookXml = await sourceZip.file('xl/workbook.xml').async('string');
            const relationshipsXml = await sourceZip.file('xl/_rels/workbook.xml.rels').async('string');
            const workbookDocument = parseXml(workbookXml, 'workbook sheet references');
            const relationshipsDocument = parseXml(relationshipsXml, 'workbook relationships');
            const sheetPaths = getSheetPathMap(workbookDocument, relationshipsDocument);
            await loadCellPresentation(sourceZip, sheetPaths, state.visibleSheets);
            for (const sheetName of state.visibleSheets) {
                state.imagesBySheet[sheetName] = await loadSheetImages(sourceZip, sheetPaths.get(sheetName));
            }
            state.workbook.SheetNames.forEach((sheetName) => {
                const sheet = state.workbook.Sheets[sheetName];
                const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
                for (let row = range.s.r; row <= range.e.r; row++) {
                    for (let col = range.s.c; col <= range.e.c; col++) {
                        const address = XLSX.utils.encode_cell({ r: row, c: col });
                        state.originalValues[cellKey(sheetName, address)] = getCellValue(sheet[address]);
                    }
                }
            });
            sanitizeWorkbook();
            const savedForm = config.savedForms[formKey] || {};
            const savedCells = savedForm.cells && typeof savedForm.cells === 'object'
                ? savedForm.cells
                : savedForm;
            const savedLayout = savedForm.layout && typeof savedForm.layout === 'object' ? savedForm.layout : {};
            state.visibleSheets.forEach((sheetName) => {
                if (savedLayout[sheetName]) applySavedLayout(sheetName, savedLayout[sheetName]);
                else state.layoutChanges[sheetName] = {
                    rows: [], columns: [], rowOperations: [], columnOperations: [],
                    rowHeights: {}, columnWidths: {}
                };
            });
            Object.keys(savedCells).forEach((key) => {
                const parts = splitCellKey(key);
                const sheet = state.workbook.Sheets[parts.sheetName];
                if (!state.visibleSheets.includes(parts.sheetName) || !sheet ||
                    !/^[A-Z]{1,3}[1-9][0-9]{0,5}$/.test(parts.address)) return;
                const range = XLSX.utils.decode_range(sheet['!ref'] || 'A1:A1');
                const address = XLSX.utils.decode_cell(parts.address);
                if (address.r > range.e.r || address.c > range.e.c) return;
                const cell = sheet[parts.address];
                if (!cell || !cell.f) addOverride(parts.sheetName, parts.address, savedCells[key]);
            });
            clearAnnualTableBodies(formKey);
            const tableCopies = getAnnualTableCopies(formKey);
            applyAnnualTableCopies(tableCopies);
            Array.from(new Set((Array.isArray(template.tableCopies) ? template.tableCopies : [])
                .map((rule) => rule && rule.sheet).filter(Boolean))).forEach((sheetName) => {
                syncAnnualTablePageRanges(sheetName);
            });
            state.currentSheet = state.visiblePages[0].sheet;
            const range = XLSX.utils.decode_range(state.workbook.Sheets[state.currentSheet]['!ref'] || 'A1:A1');
            const firstPage = state.visiblePages[0];
            state.selectedCell = {
                r: Number.isInteger(firstPage.startRow) ? firstPage.startRow - 1 : range.s.r,
                c: range.s.c
            };
            renderTabs();
            renderSheet();
        } catch (error) {
            sheetContainer.innerHTML = '';
            showAlert(editorAlert, error.message || 'Unable to open the annual workbook.', true);
        }
    }

    if (createFolderButton && !config.readOnly) {
        createFolderButton.addEventListener('click', async () => {
            clearAlert(pageAlert);
            const formData = new FormData();
            formData.append('csrf_token', config.csrfToken);
            try {
                const response = await fetch(config.basePath + 'api/annual/create_folder', {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Unable to create a folder.');
                window.location.href = config.basePath + 'annual?folder=' + encodeURIComponent(result.folder);
            } catch (error) {
                showAlert(pageAlert, error.message || 'Unable to create a folder.', true);
            }
        });
    }

    document.querySelectorAll('.annual-rename-folder').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById('annualRenameOldName').value = button.dataset.folder;
            document.getElementById('annualRenameNewName').value = button.dataset.folder;
            clearAlert(document.getElementById('annualRenameAlert'));
            renameModal.classList.remove('hidden');
            document.getElementById('annualRenameNewName').focus();
        });
    });

    document.querySelectorAll('[data-close-rename]').forEach((button) => {
        button.addEventListener('click', () => renameModal.classList.add('hidden'));
    });

    if (!config.readOnly && renameForm) renameForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearAlert(pageAlert);
        try {
            const response = await fetch(config.basePath + 'api/annual/rename_folder', {
                method: 'POST',
                body: new FormData(renameForm)
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Unable to rename the folder.');
            window.location.href = config.basePath + 'annual?folder=' + encodeURIComponent(result.folder);
        } catch (error) {
            showAlert(document.getElementById('annualRenameAlert'), error.message || 'Unable to rename the folder.', true);
        }
    });

    document.querySelectorAll('.annual-attachment-form').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            const status = form.querySelector('[data-upload-status]');
            const input = form.querySelector('input[type="file"]');
            const documentKey = form.elements.namedItem('document').value;
            if (!input.files || input.files.length === 0) {
                status.textContent = 'Choose a file to upload.';
                status.classList.add('text-rose-700');
                return;
            }
            const maxFiles = Number(input.dataset.maxFiles || 1);
            if (input.files.length > maxFiles) {
                status.textContent = `Select no more than ${maxFiles} ${input.multiple ? 'photos' : 'file'}.`;
                status.classList.add('text-rose-700');
                return;
            }

            button.disabled = true;
            status.textContent = 'Uploading...';
            status.classList.remove('text-rose-700', 'text-emerald-700');
            try {
                const response = await fetch(config.basePath + 'api/annual/upload_attachment', {
                    method: 'POST',
                    body: new FormData(form)
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Unable to upload this attachment.');
                }

                if (!Array.isArray(result.files) || result.files.length === 0 ||
                    result.files.some((fileName) => typeof fileName !== 'string')) {
                    throw new Error('The upload completed, but its file list could not be loaded. Reload the page to verify it.');
                }
                const links = form.parentElement.querySelector('[data-attachment-links]');
                links.textContent = '';
                result.files.forEach((fileName, index) => {
                    const query = new URLSearchParams({
                        owner_id: String(config.ownerId),
                        folder: config.folder,
                        document: documentKey,
                        file: fileName
                    });
                    const link = document.createElement('a');
                    link.dataset.attachmentLink = '';
                    link.href = config.basePath + 'api/annual/attachment?' + query.toString();
                    link.className = 'mb-2 block text-center text-[10px] font-semibold text-blue-700 hover:text-blue-900';
                    link.textContent = input.multiple
                        ? `View uploaded photo ${index + 1}`
                        : 'View uploaded file';
                    if (input.multiple) {
                        link.dataset.annualImage = '';
                    } else {
                        link.target = '_blank';
                        link.rel = 'noopener';
                    }
                    links.appendChild(link);
                });
                links.hidden = false;
                links.classList.remove('hidden');
                status.textContent = input.multiple
                    ? `${result.files.length} photo${result.files.length === 1 ? '' : 's'} uploaded. Select new photos to replace.`
                    : 'Uploaded. Select a new file to replace it.';
                status.classList.add('text-emerald-700');
                input.value = '';
                const table = form.closest('table');
                const uploadedCount = table.querySelectorAll('[data-attachment-links]:not([hidden])').length;
                const totalCount = table.querySelectorAll('.annual-attachment-form').length;
                const complianceStatus = uploadedCount === totalCount
                    ? 'Fully Complied'
                    : 'In Progress';
                const complianceClass = uploadedCount === totalCount
                    ? ['border-emerald-200', 'bg-emerald-50', 'text-emerald-800']
                    : ['border-amber-200', 'bg-amber-50', 'text-amber-900'];
                table.querySelectorAll('[data-compliance-status]').forEach((badge) => {
                    badge.textContent = complianceStatus;
                    badge.classList.remove(
                        'border-emerald-200', 'bg-emerald-50', 'text-emerald-800',
                        'border-amber-200', 'bg-amber-50', 'text-amber-900'
                    );
                    badge.classList.add(...complianceClass);
                });
            } catch (error) {
                status.textContent = error.message || 'Unable to upload this attachment.';
                status.classList.add('text-rose-700');
            } finally {
                button.disabled = false;
            }
        });
    });

    if (!config.folder || !editor) return;

    document.querySelectorAll('.annual-open-workbook').forEach((button) => {
        button.addEventListener('click', () => openWorkbook(button.dataset.form));
    });
    if (saveButton && !config.readOnly) {
        saveButton.addEventListener('click', () => saveCurrentForm(true).catch(() => {}));
    }
    if (exportButton && !config.readOnly) exportButton.addEventListener('click', exportWorkbook);
    if (addTableButton && !config.readOnly) {
        addTableButton.addEventListener('click', () => {
            const page = state.visiblePages[state.currentPageIndex];
            if (!state.workbook || !canAddAnnualTable(state.formKey, page)) return;
            clearAlert(editorAlert);
            collectCurrentCells();
            try {
                const template = config.templates[state.formKey];
                const rule = template.tableCopies.find((item) => item &&
                    item.sheet === page.sheet &&
                    (!item.pageLabel || item.pageLabel === page.label));
                if (!rule) throw new Error('Unable to find the table configuration for this page.');
                const copy = getAnnualTableCopies(state.formKey, rule.id)
                    .find((item) => item.ruleId === rule.id);
                if (!copy) throw new Error('Unable to prepare another matching table.');
                const newTableStart = copy.insertAt + copy.gapRows;
                applyAnnualTableCopies([copy]);
                syncAnnualTablePageRanges(page.sheet);
                state.currentSheet = page.sheet;
                const range = XLSX.utils.decode_range(
                    state.workbook.Sheets[page.sheet]['!ref'] || 'A1:A1'
                );
                state.selectedCell = { r: newTableStart, c: range.s.c };
                renderTabs();
                renderSheet();
                const selectedAddress = XLSX.utils.encode_cell(state.selectedCell);
                const selected = sheetContainer.querySelector('[data-cell="' + selectedAddress + '"]');
                if (selected) selected.scrollIntoView({ behavior: 'smooth', block: 'center' });
                showAlert(editorAlert, 'Another matching table has been added. Save Draft to keep this change.');
            } catch (error) {
                showAlert(editorAlert, error.message || 'Unable to add another matching table.', true);
            }
        });
    }
    if (addRowAboveButton) {
        addRowAboveButton.addEventListener('click', () => {
            if (!state.workbook || !state.selectedCell) return;
            collectCurrentCells();
            const insertAt = state.selectedCell.r;
            try {
                insertSelectedTableRow(state.currentSheet, insertAt);
                state.selectedCell = { r: insertAt, c: state.selectedCell.c };
                renderSheet();
            } catch (error) {
                showAlert(editorAlert, error.message || 'Unable to add a row.', true);
            }
        });
    }
    if (addRowButton) {
        addRowButton.addEventListener('click', () => {
            if (!state.workbook || !state.selectedCell) return;
            collectCurrentCells();
            const insertAt = state.selectedCell.r + 1;
            try {
                insertSelectedTableRow(state.currentSheet, insertAt);
                state.selectedCell = { r: insertAt, c: state.selectedCell.c };
                renderSheet();
            } catch (error) {
                showAlert(editorAlert, error.message || 'Unable to add a row.', true);
            }
        });
    }
    if (addColumnBeforeButton) {
        addColumnBeforeButton.addEventListener('click', () => {
            if (!state.workbook || !state.selectedCell) return;
            collectCurrentCells();
            const insertAt = state.selectedCell.c;
            try {
                insertSheetColumn(state.currentSheet, insertAt, true);
                state.selectedCell = { r: state.selectedCell.r, c: insertAt };
                renderSheet();
            } catch (error) {
                showAlert(editorAlert, error.message || 'Unable to add a column.', true);
            }
        });
    }
    if (addColumnAfterButton) {
        addColumnAfterButton.addEventListener('click', () => {
            if (!state.workbook || !state.selectedCell) return;
            collectCurrentCells();
            const insertAt = state.selectedCell.c + 1;
            try {
                insertSheetColumn(state.currentSheet, insertAt, true);
                state.selectedCell = { r: state.selectedCell.r, c: insertAt };
                renderSheet();
            } catch (error) {
                showAlert(editorAlert, error.message || 'Unable to add a column.', true);
            }
        });
    }
    if (clearCellButton) clearCellButton.addEventListener('click', clearSelectedCell);
    if (deleteRowButton) {
        deleteRowButton.addEventListener('click', () => {
            if (!state.workbook || !state.selectedCell) return;
            const rowNumber = state.selectedCell.r + 1;
            if (!window.confirm(
                'Delete row ' + rowNumber + '? All cells in this row will be removed from this draft and its Excel export.'
            )) return;
            collectCurrentCells();
            const deleteAt = state.selectedCell.r;
            try {
                deleteSheetRow(state.currentSheet, deleteAt, true);
                const range = XLSX.utils.decode_range(state.workbook.Sheets[state.currentSheet]['!ref']);
                state.selectedCell = {
                    r: Math.min(deleteAt, range.e.r),
                    c: Math.min(state.selectedCell.c, range.e.c)
                };
                renderSheet();
                showAlert(editorAlert, 'Row deleted. Save the draft to keep this change.', false);
            } catch (error) {
                showAlert(editorAlert, error.message || 'Unable to delete the selected row.', true);
            }
        });
    }
    if (deleteColumnButton) {
        deleteColumnButton.addEventListener('click', () => {
            if (!state.workbook || !state.selectedCell) return;
            const columnName = XLSX.utils.encode_col(state.selectedCell.c);
            if (!window.confirm(
                'Delete column ' + columnName + '? All cells in this column will be removed from this draft and its Excel export.'
            )) return;
            collectCurrentCells();
            const deleteAt = state.selectedCell.c;
            try {
                deleteSheetColumn(state.currentSheet, deleteAt, true);
                const range = XLSX.utils.decode_range(state.workbook.Sheets[state.currentSheet]['!ref']);
                state.selectedCell = {
                    r: Math.min(state.selectedCell.r, range.e.r),
                    c: Math.min(deleteAt, range.e.c)
                };
                renderSheet();
                showAlert(editorAlert, 'Column deleted. Save the draft to keep this change.', false);
            } catch (error) {
                showAlert(editorAlert, error.message || 'Unable to delete the selected column.', true);
            }
        });
    }
    document.getElementById('annualCloseButton').addEventListener('click', () => {
        editor.classList.add('hidden');
        state.workbook = null;
        state.sourceBuffer = null;
        state.edits = {};
        state.originalValues = {};
        state.layoutChanges = {};
        state.visiblePages = [];
        state.currentPageIndex = 0;
        state.selectedCell = null;
    });
})();
