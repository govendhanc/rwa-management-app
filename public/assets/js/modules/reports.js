/* Reports: export-ready tables, income/expense period switcher, statement Excel export, print. */
(function ($, App) {
    'use strict';

    $(function () {
        if ($('#outstandingTable').length) {
            App.dataTable('#outstandingTable', {
                exportTitle: $('#outstandingTable').data('title'),
                order: [[8, 'desc']],
                pageLength: 100,
                columnDefs: [{ targets: 2, responsivePriority: 1 }, { targets: 8, responsivePriority: 2 }, { targets: 0, responsivePriority: 3 }]
            });
        }
        if ($('#collectionTable').length) {
            App.dataTable('#collectionTable', {
                exportTitle: $('#collectionTable').data('title'),
                order: [[0, 'asc']],
                paging: false,
                columnDefs: [{ targets: 0, responsivePriority: 1 }, { targets: 7, responsivePriority: 2 }]
            });
        }

        /* Income & expense: show only the inputs for the chosen period type */
        var $type = $('#type');
        if ($type.length) {
            var sync = function () {
                $('.js-ie').each(function () {
                    var show = $(this).data('type') === $type.val();
                    $(this).toggleClass('d-none', !show).find('input').prop('disabled', !show);
                });
            };
            $type.on('change', sync);
            sync();
        }
        $('#printReport').on('click', function () { window.print(); });

        /* Owner statement ledger -> Excel (uses the bundled DataTables/JSZip export) */
        $('#statementExcel').on('click', function () {
            var $ledger = $('#statementLedger');
            if (!$ledger.length) {
                return;
            }
            var $copy = $ledger.clone().attr('id', 'ledgerExport').addClass('d-none');
            $('body').append($copy);
            var title = document.title + ' - ' + $('#owner_id option:selected').text();
            var dt = $copy.DataTable({
                paging: false, ordering: false, searching: false, info: false,
                // Association letterhead rows on top; the filename stays the statement title as before
                buttons: [{ extend: 'excelHtml5', title: null, filename: title, customize: function (xlsx) { App.branding.excel(xlsx, title); } }],
                dom: 'B'
            });
            dt.button(0).trigger();
            window.setTimeout(function () { dt.destroy(); $copy.remove(); }, 1000);
        });

        /* Month-wise paid / unpaid: summary and owner tables (standard exports) */
        if ($('#mwSummary').length) {
            App.dataTable('#mwSummary', { exportTitle: $('#mwSummary').data('title'), order: [[0, 'asc']], paging: false });
        }
        if ($('#mwDetail').length) {
            App.dataTable('#mwDetail', {
                exportTitle: $('#mwDetail').data('title'),
                order: [[0, 'asc'], [1, 'asc']],
                pageLength: 100,
                columnDefs: [{ targets: 2, responsivePriority: 1 }, { targets: 8, responsivePriority: 2 }, { targets: 9, responsivePriority: 3 }]
            });
        }

        /* Month-wise "Full Excel": sheet 1 = month summary, sheet 2 = owner details (both with the letterhead) */
        var MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        var REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

        var xmlText = function (v) {
            return String(v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        };

        var addSummarySheet = function (xlsx, data) {
            // Number style #,##0.00 (built-in format 4) for the money columns
            var styles = xlsx.xl['styles.xml'];
            var xfs = styles.getElementsByTagName('cellXfs')[0];
            var xf = styles.createElementNS(styles.documentElement.namespaceURI, 'xf');
            xf.setAttribute('numFmtId', '4');
            xf.setAttribute('fontId', '0');
            xf.setAttribute('fillId', '0');
            xf.setAttribute('borderId', '0');
            xf.setAttribute('applyNumberFormat', '1');
            xfs.appendChild(xf);
            var count = xfs.getElementsByTagName('xf').length;
            xfs.setAttribute('count', String(count));
            var money = count - 1;

            var heads = ['Month', 'Plots', 'Owners', 'Paid', 'Partially Paid', 'Unpaid', 'Expected', 'Waived', 'Collected', 'Outstanding'];
            var cell = function (col, r, v, s) {
                var ref = String.fromCharCode(65 + col) + r;
                if (typeof v === 'number') {
                    return '<c r="' + ref + '"' + (s !== undefined ? ' s="' + s + '"' : '') + '><v>' + v + '</v></c>';
                }
                return '<c r="' + ref + '" t="inlineStr"' + (s !== undefined ? ' s="' + s + '"' : '') + '><is><t>' + xmlText(v) + '</t></is></c>';
            };
            var rowsXml = '<row r="1">' + heads.map(function (h, i) { return cell(i, 1, h, 2); }).join('') + '</row>';
            var totals = [0, 0, 0, 0, 0];   // plots, then expected / waived / collected / outstanding in paise
            data.summary.forEach(function (s, i) {
                var r = i + 2;
                var cells = [cell(0, r, s[0])];
                for (var c = 1; c <= 5; c++) {
                    cells.push(cell(c, r, Number(s[c])));
                }
                for (c = 6; c <= 9; c++) {
                    cells.push(cell(c, r, Number(s[c]), money));
                    totals[c - 5] += Math.round(Number(s[c]) * 100);
                }
                totals[0] += Number(s[1]);
                rowsXml += '<row r="' + r + '">' + cells.join('') + '</row>';
            });
            var tr = data.summary.length + 2;
            rowsXml += '<row r="' + tr + '">' + cell(0, tr, 'Total', 2) + cell(1, tr, totals[0]) +
                [1, 2, 3, 4].map(function (k) { return cell(5 + k, tr, totals[k] / 100, money); }).join('') + '</row>';

            var sheet = $.parseXML('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
                '<worksheet xmlns="' + MAIN_NS + '" xmlns:r="' + REL_NS + '">' +
                '<cols><col min="1" max="1" width="20" customWidth="1"/><col min="2" max="6" width="13" customWidth="1"/><col min="7" max="10" width="16" customWidth="1"/></cols>' +
                '<sheetData>' + rowsXml + '</sheetData><mergeCells count="0"/></worksheet>');
            xlsx.xl.worksheets['sheet2.xml'] = sheet;

            // Register the sheet: content type, workbook relationship, and first position in the workbook
            var types = xlsx['[Content_Types].xml'];
            var override = types.createElementNS(types.documentElement.namespaceURI, 'Override');
            override.setAttribute('PartName', '/xl/worksheets/sheet2.xml');
            override.setAttribute('ContentType', 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml');
            types.documentElement.appendChild(override);

            var rels = xlsx.xl._rels['workbook.xml.rels'];
            var rel = rels.createElementNS(rels.documentElement.namespaceURI, 'Relationship');
            rel.setAttribute('Id', 'rIdMonthSummary');
            rel.setAttribute('Type', REL_NS + '/worksheet');
            rel.setAttribute('Target', 'worksheets/sheet2.xml');
            rels.documentElement.appendChild(rel);

            var book = xlsx.xl['workbook.xml'];
            var sheets = book.getElementsByTagName('sheets')[0];
            var entry = book.createElementNS(MAIN_NS, 'sheet');
            entry.setAttribute('name', 'Month Summary');
            entry.setAttribute('sheetId', '2');
            entry.setAttributeNS(REL_NS, 'r:id', 'rIdMonthSummary');
            sheets.insertBefore(entry, sheets.firstChild);

            App.branding.excel(xlsx, data.title + ' - Month Summary', 'sheet2.xml');
        };

        $('#monthwiseExcel').on('click', function () {
            var data;
            try {
                data = JSON.parse($('#mwData').text());
            } catch (e) {
                return;
            }
            var heads = ['Month', 'Plot', 'Owner ID', 'Owner', 'Maintenance', 'Waived', 'Paid', 'Payment Date', 'Receipt No', 'Status', 'Outstanding'];
            var $table = $('<table class="d-none"><thead><tr></tr></thead><tbody></tbody></table>');
            heads.forEach(function (h) { $table.find('thead tr').append($('<th></th>').text(h)); });
            data.details.forEach(function (row) {
                var $tr = $('<tr></tr>');
                row.forEach(function (v) { $tr.append($('<td></td>').text(v)); });
                $table.find('tbody').append($tr);
            });
            $('body').append($table);
            var dt = $table.DataTable({
                paging: false, ordering: false, searching: false, info: false, dom: 'B',
                buttons: [{
                    extend: 'excelHtml5', title: null, filename: data.title, sheetName: 'Owner Details',
                    customize: function (xlsx) {
                        App.branding.excel(xlsx, data.title);
                        addSummarySheet(xlsx, data);
                    }
                }]
            });
            dt.button(0).trigger();
            window.setTimeout(function () { dt.destroy(); $table.remove(); }, 1000);
        });
    });
})(window.jQuery, window.App);
