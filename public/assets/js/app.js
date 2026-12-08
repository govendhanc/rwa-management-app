/* =====================================================================
   ROWA Portal - shared front-end behaviour
   - CSRF token on every jQuery AJAX POST (CodeIgniter 3 checks the POST field)
   - Toasts, confirmation dialog, button loading state, double-submit guard
   - Global AJAX error handling (session timeout, permission, CSRF)
   - DataTables defaults with Excel / CSV / PDF / Print export
   - Mobile sidebar
   ===================================================================== */
(function (window, $) {
    'use strict';

    var meta = function (name) {
        var el = document.querySelector('meta[name="' + name + '"]');
        return el ? el.getAttribute('content') : '';
    };

    var App = {
        baseUrl: meta('base-url'),
        currency: meta('currency-symbol') || '₹',
        waMode: meta('wa-mode') || 'click_to_chat'
    };

    /* ---------------------------------------------------------------
       URLs & CSRF
       ------------------------------------------------------------ */
    App.url = function (path) {
        return App.baseUrl.replace(/\/+$/, '') + '/' + String(path || '').replace(/^\/+/, '');
    };

    App.csrf = function () {
        var cookieName = meta('csrf-cookie');
        var match = cookieName ? document.cookie.match(new RegExp('(?:^|; )' + cookieName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)')) : null;
        return {
            name: meta('csrf-name'),
            hash: match ? decodeURIComponent(match[1]) : meta('csrf-hash')
        };
    };

    if ($) {
        $.ajaxPrefilter(function (options) {
            var type = (options.type || options.method || 'GET').toUpperCase();
            if (type !== 'POST') {
                return;
            }
            var token = App.csrf();
            if (!token.name) {
                return;
            }
            if (window.FormData && options.data instanceof FormData) {
                if (!options.data.has(token.name)) {
                    options.data.append(token.name, token.hash);
                }
            } else if (typeof options.data === 'string' || options.data === undefined || options.data === null) {
                var data = options.data || '';
                if (data.indexOf(encodeURIComponent(token.name) + '=') === -1) {
                    options.data = data + (data ? '&' : '') + encodeURIComponent(token.name) + '=' + encodeURIComponent(token.hash);
                }
            } else if ($.isPlainObject(options.data)) {
                options.data[token.name] = token.hash;
                options.data = $.param(options.data);
            }
        });

        $.ajaxSetup({
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            dataType: 'json'
        });

        $(document).ajaxError(function (event, xhr, settings) {
            if (settings.suppressGlobalError) {
                return;
            }
            App.handleAjaxError(xhr);
        });
    }

    App.handleAjaxError = function (xhr) {
        var response = xhr.responseJSON || {};
        if (xhr.status === 401) {
            App.toast(response.message || 'Your session has expired. Please log in again.', 'warning');
            window.setTimeout(function () {
                window.location.href = response.redirect || App.url('auth/login?timeout=1');
            }, 1500);
            return;
        }
        if (xhr.status === 403 && !response.message) {
            App.toast('The request was blocked (security token expired). Please refresh the page and try again.', 'error');
            return;
        }
        if (xhr.status === 0) {
            App.toast('Network error. Please check your connection.', 'error');
            return;
        }
        App.toast(response.message || 'Something went wrong. Please try again.', 'error');
    };

    /* ---------------------------------------------------------------
       Formatting
       ------------------------------------------------------------ */
    App.escape = function (value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    };

    App.money = function (amount, withSymbol) {
        var n = Number(amount || 0);
        var formatted = n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return (withSymbol === false ? '' : App.currency) + formatted;
    };

    /* ---------------------------------------------------------------
       Toasts
       ------------------------------------------------------------ */
    var toastStyles = {
        success: { bg: 'text-bg-success', icon: 'fa-circle-check' },
        error: { bg: 'text-bg-danger', icon: 'fa-circle-exclamation' },
        warning: { bg: 'text-bg-warning', icon: 'fa-triangle-exclamation' },
        info: { bg: 'text-bg-primary', icon: 'fa-circle-info' }
    };

    App.toast = function (message, type) {
        var container = document.getElementById('toastContainer');
        if (!container || !window.bootstrap) {
            window.alert(message);
            return;
        }
        var style = toastStyles[type] || toastStyles.info;
        var el = document.createElement('div');
        el.className = 'toast align-items-center border-0 ' + style.bg;
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');
        el.innerHTML = '<div class="d-flex"><div class="toast-body"><i class="fa-solid ' + style.icon + ' me-2"></i>' +
            App.escape(message) + '</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>';
        container.appendChild(el);
        var toast = new window.bootstrap.Toast(el, { delay: type === 'error' ? 7000 : 4000 });
        el.addEventListener('hidden.bs.toast', function () { el.remove(); });
        toast.show();
    };

    /* ---------------------------------------------------------------
       Confirmation dialog -> Promise<string|true>
       App.confirm({ title, message, confirmText, variant, requireReason, reasonLabel })
       Resolves with the reason (when requireReason) or true; rejects on cancel.
       ------------------------------------------------------------ */
    App.confirm = function (opts) {
        opts = opts || {};
        return new Promise(function (resolve, reject) {
            var modalEl = document.getElementById('confirmModal');
            if (!modalEl || !window.bootstrap) {
                if (window.confirm(opts.message || 'Are you sure?')) {
                    resolve(true);
                } else {
                    reject();
                }
                return;
            }
            var okBtn = document.getElementById('confirmModalOk');
            var reasonWrap = document.getElementById('confirmModalReasonWrap');
            var reasonInput = document.getElementById('confirmModalReason');

            document.getElementById('confirmModalTitle').textContent = opts.title || 'Please confirm';
            document.getElementById('confirmModalMessage').textContent = opts.message || 'Are you sure?';
            document.getElementById('confirmModalReasonLabel').textContent = opts.reasonLabel || 'Reason';
            okBtn.textContent = opts.confirmText || 'Confirm';
            okBtn.className = 'btn btn-' + (opts.variant || 'danger');
            reasonWrap.classList.toggle('d-none', !opts.requireReason);
            reasonInput.value = '';
            reasonInput.classList.remove('is-invalid');

            var modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
            var confirmed = false;

            var onOk = function () {
                if (opts.requireReason) {
                    var reason = reasonInput.value.trim();
                    if (reason.length < 3) {
                        reasonInput.classList.add('is-invalid');
                        reasonInput.focus();
                        return;
                    }
                    confirmed = reason;
                } else {
                    confirmed = true;
                }
                modal.hide();
            };
            var onHidden = function () {
                okBtn.removeEventListener('click', onOk);
                modalEl.removeEventListener('hidden.bs.modal', onHidden);
                if (confirmed !== false) {
                    resolve(confirmed);
                } else {
                    reject();
                }
            };
            okBtn.addEventListener('click', onOk);
            modalEl.addEventListener('hidden.bs.modal', onHidden);
            modal.show();
        });
    };

    /* ---------------------------------------------------------------
       Button loading state
       ------------------------------------------------------------ */
    App.loading = function (button, isLoading, text) {
        var $btn = $(button);
        if (!$btn.length) {
            return;
        }
        if (isLoading) {
            if ($btn.attr('data-loading') === 'true') {
                return;
            }
            $btn.data('original-html', $btn.html());
            $btn.attr('data-loading', 'true').prop('disabled', true)
                .html('<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>' + App.escape(text || 'Please wait...'));
        } else {
            $btn.removeAttr('data-loading').prop('disabled', false).html($btn.data('original-html'));
        }
    };

    /* ---------------------------------------------------------------
       Show server-side validation errors on a form
       errors: { field_name: "message" }
       ------------------------------------------------------------ */
    App.showFormErrors = function (form, errors) {
        var $form = $(form);
        $form.find('.is-invalid').removeClass('is-invalid');
        $form.find('.invalid-feedback.js-error').remove();
        $.each(errors || {}, function (field, message) {
            var $input = $form.find('[name="' + field + '"]');
            if (!$input.length) {
                return;
            }
            $input.addClass('is-invalid');
            var $feedback = $('<div class="invalid-feedback js-error"></div>').text(message);
            var $group = $input.closest('.input-group');
            ($group.length ? $group : $input).after($feedback);
        });
        var $first = $form.find('.is-invalid').first();
        if ($first.length) {
            $first.trigger('focus');
        }
    };

    App.clearFormErrors = function (form) {
        $(form).find('.is-invalid').removeClass('is-invalid');
        $(form).find('.invalid-feedback.js-error').remove();
    };

    /* ---------------------------------------------------------------
       DataTables defaults
       ------------------------------------------------------------ */
    /* ---------------------------------------------------------------
       Association branding for exported reports (letterhead + centre logo watermark).
       Data comes from #reportBranding (Settings -> Association, see report_branding()).
       Presentation only: the exported rows, columns and values are never changed.
       ------------------------------------------------------------ */
    App.branding = (function () {
        var BRAND = '#163d70';
        var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        var data;
        var logo = null;          // { uri: data URI, w: natural width, h: natural height }
        var state = 'idle';       // idle | loading | done
        var waiting = [];

        function info() {
            if (data === undefined) {
                data = null;
                try {
                    data = JSON.parse($('#reportBranding').text() || 'null');
                } catch (e) { /* no branding block on this page */ }
            }
            return data;
        }

        function pad(n) {
            return (n < 10 ? '0' : '') + n;
        }

        // Same style as fmt_datetime(): 04-Dec-2026 03:30 PM
        function stamp() {
            var d = new Date();
            var h = d.getHours() % 12 || 12;
            return pad(d.getDate()) + '-' + MONTHS[d.getMonth()] + '-' + d.getFullYear() + ' ' +
                pad(h) + ':' + pad(d.getMinutes()) + ' ' + (d.getHours() < 12 ? 'AM' : 'PM');
        }

        function finish() {
            state = 'done';
            var queue = waiting;
            waiting = [];
            queue.forEach(function (cb) { cb(); });
        }

        /* Load the logo once as a data URI (pdfmake and the print window need an embedded image). */
        function load(cb) {
            if (cb) {
                waiting.push(cb);
            }
            if (state === 'done') {
                finish();
                return;
            }
            if (state === 'loading') {
                return;
            }
            var d = info();
            if (!d || !d.logo || !window.fetch || !window.FileReader) {
                finish();
                return;
            }
            state = 'loading';
            window.fetch(d.logo, { credentials: 'same-origin' })
                .then(function (res) {
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    return res.blob();
                })
                .then(function (blob) {
                    var reader = new FileReader();
                    reader.onload = function () {
                        var img = new Image();
                        img.onload = function () {
                            if (img.naturalWidth > 0 && img.naturalHeight > 0 && /^data:image\/(jpeg|png)/.test(reader.result)) {
                                logo = { uri: reader.result, w: img.naturalWidth, h: img.naturalHeight };
                            }
                            finish();
                        };
                        img.onerror = finish;
                        img.src = reader.result;
                    };
                    reader.onerror = finish;
                    reader.readAsDataURL(blob);
                })
                .catch(function (err) {
                    if (window.console) {
                        window.console.warn('Association logo not added to export:', err);
                    }
                    finish();
                });
        }

        /*
         * Run a Buttons action once the logo is ready (normally instant - it is preloaded when the table
         * starts). Print opens a popup, which browsers only allow straight from the click, so it never
         * waits: in the rare case the logo is still loading it prints without it.
         */
        function wrapAction(name) {
            return function () {
                var self = this;
                var args = arguments;
                var run = function () {
                    $.fn.dataTable.ext.buttons[name].action.apply(self, args);
                };
                if (name === 'print' && state !== 'done') {
                    load();
                    run();
                    return;
                }
                load(run);
            };
        }

        /* ---------- PDF (pdfmake via DataTables pdfHtml5) ---------- */
        function pdf(doc, title) {
            var d = info();
            if (!d) {
                return;
            }
            var side = 30;
            var logoW = 50;
            var generated = stamp();
            doc.pageMargins = [side, 104, side, 40];

            doc.header = function (currentPage, pageCount, pageSize) {
                var middle = [{ text: d.name, bold: true, fontSize: 15, color: BRAND, alignment: 'center', characterSpacing: 0.3, noWrap: true }];
                (d.details || []).forEach(function (line) {
                    middle.push({ text: line, fontSize: 8.5, color: '#374151', alignment: 'center', lineHeight: 1.15 });
                });
                return {
                    margin: [side, 16, side, 0],
                    stack: [
                        {
                            columns: [
                                logo ? { image: logo.uri, fit: [logoW, logoW], width: logoW } : { text: '', width: logoW },
                                { stack: middle, width: '*' },
                                { text: '', width: logoW }
                            ],
                            columnGap: 8
                        },
                        { canvas: [{ type: 'line', x1: 0, y1: 0, x2: pageSize.width - side * 2, y2: 0, lineWidth: 1.5, lineColor: BRAND }], margin: [0, 6, 0, 0] }
                    ]
                };
            };

            doc.footer = function (currentPage, pageCount) {
                return {
                    margin: [side, 14, side, 0],
                    columns: [
                        { text: title + '  |  Generated on ' + generated, fontSize: 7.5, color: '#6b7280' },
                        { text: 'Page ' + currentPage + ' of ' + pageCount, fontSize: 7.5, color: '#6b7280', alignment: 'right', width: 90 }
                    ]
                };
            };

            if (logo) {
                doc.background = function (currentPage, pageSize) {
                    var w = Math.min(240, pageSize.width * 0.35);
                    var h = w * logo.h / logo.w;
                    return { image: logo.uri, width: w, height: h, opacity: 0.09, absolutePosition: { x: (pageSize.width - w) / 2, y: (pageSize.height - h) / 2 } };
                };
            }

            // Report title (already the first content item) + generation date
            doc.styles.title = { alignment: 'center', fontSize: 13, bold: true, color: BRAND, margin: [0, 0, 0, 2] };
            if (!doc.content.length || doc.content[0].style !== 'title') {
                doc.content.unshift({ text: title, style: 'title' });
            }
            doc.content.splice(1, 0, { text: 'Generated on ' + generated, alignment: 'center', fontSize: 8, color: '#4b5563', margin: [0, 0, 0, 8] });

            // Let the watermark show through the zebra rows (same colours, slightly translucent)
            if (doc.styles.tableBodyOdd) {
                doc.styles.tableBodyOdd.fillOpacity = 0.6;
            }
        }

        /* ---------- Browser print (DataTables print view) ---------- */
        function letterheadHtml() {
            var d = info();
            var esc = App.escape;
            var lines = (d.details || []).map(function (line) {
                return '<div class="bh-line">' + esc(line) + '</div>';
            }).join('');
            return '<table class="bh-table"><tr>' +
                '<td class="bh-side">' + (logo ? '<img src="' + logo.uri + '" alt="">' : '') + '</td>' +
                '<td class="bh-mid"><div class="bh-name">' + esc(d.name) + '</div>' + lines + '</td>' +
                '<td class="bh-side"></td>' +
                '</tr></table><div class="bh-rule"></div>';
        }

        function print(win, title) {
            var d = info();
            if (!d) {
                return;
            }
            var doc = win.document;
            var css =
                '@page { size: A4; margin: 12mm 10mm 14mm; @bottom-left { content: "Generated on ' + stamp() + '"; font-size: 8pt; color: #6b7280; } @bottom-right { content: "Page " counter(page) " of " counter(pages); font-size: 8pt; color: #6b7280; } }' +
                'body.dt-print-view { margin: 0; background: transparent; }' +
                '.bh-frame { width: 100%; border-collapse: collapse; }' +
                '.bh-frame > thead > tr > td, .bh-frame > tbody > tr > td { padding: 0; border: 0; }' +
                '.bh-head { padding-bottom: 8px !important; }' +
                '.bh-table { width: 100%; border-collapse: collapse; }' +
                '.bh-table td { padding: 0; border: 0; vertical-align: top; }' +
                '.bh-side { width: 80px; }' +
                '.bh-side img { width: 74px; height: auto; }' +
                '.bh-mid { text-align: center; }' +
                '.bh-name { font-size: 17px; font-weight: bold; color: ' + BRAND + '; letter-spacing: 0.3px; line-height: 1.25; white-space: nowrap; }' +
                '.bh-line { font-size: 10px; color: #374151; line-height: 1.45; }' +
                '.bh-rule { border-top: 2px solid ' + BRAND + '; margin-top: 10px; }' +
                'body.dt-print-view h1 { font-size: 16px; font-weight: bold; text-align: center; color: ' + BRAND + '; margin: 0 0 2px; }' +
                '.bh-generated { text-align: center; font-size: 10px; color: #4b5563; margin-bottom: 8px; }' +
                '.bh-watermark { position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: -1; pointer-events: none; }' +
                '.bh-watermark img { width: 260px; height: auto; opacity: 0.09; }' +
                // Table cells are transparent so the watermark behind them stays visible
                'body.dt-print-view table.dataTable { --bs-table-bg: transparent; background: transparent; }' +
                'body.dt-print-view table.dataTable > :not(caption) > * > * { background-color: transparent !important; }' +
                'body.dt-print-view table.dataTable thead { display: table-header-group; }' +
                'body.dt-print-view table.dataTable tr { page-break-inside: avoid; break-inside: avoid; }' +
                '@media screen { body.dt-print-view { padding: 16px; } }';
            $(doc.head).append('<style>' + css + '</style>');

            var $body = $(doc.body);
            var $content = $body.children().detach();
            var $frame = $('<table class="bh-frame"><thead><tr><td class="bh-head"></td></tr></thead><tbody><tr><td class="bh-body"></td></tr></tbody></table>');
            // A table header repeats on every printed page, so the letterhead does too
            $frame.find('.bh-head').html(letterheadHtml());
            $frame.find('.bh-body').append($content);
            var $title = $content.filter('h1').first();
            var $generated = $('<div class="bh-generated"></div>').text('Generated on ' + stamp());
            if ($title.length) {
                $title.after($generated);
            } else {
                $frame.find('.bh-body').prepend($generated).prepend($('<h1></h1>').text(title));
            }
            if (logo) {
                $body.append('<div class="bh-watermark"><img src="' + logo.uri + '" alt=""></div>');
            }
            $body.append($frame);
        }

        /* ---------- Excel (xlsx via DataTables excelHtml5) ---------- */
        function excel(xlsx, title, sheetFile) {
            var d = info();
            var sheet = xlsx.xl.worksheets[sheetFile || 'sheet1.xml'];
            var styles = xlsx.xl['styles.xml'];
            if (!d || !sheet || !styles) {
                return;
            }
            var ns = sheet.documentElement.namespaceURI;
            var sns = styles.documentElement.namespaceURI;

            // Styles: centred association name (bold, brand colour), centred report title, centred details
            function el(xml, nsUri, name, attrs) {
                var node = xml.createElementNS(nsUri, name);
                $.each(attrs || {}, function (k, v) { node.setAttribute(k, v); });
                return node;
            }
            function addFont(size, bold, rgb) {
                var fonts = styles.getElementsByTagName('fonts')[0];
                var font = el(styles, sns, 'font');
                if (bold) {
                    font.appendChild(el(styles, sns, 'b'));
                }
                font.appendChild(el(styles, sns, 'sz', { val: String(size) }));
                font.appendChild(el(styles, sns, 'color', { rgb: rgb }));
                font.appendChild(el(styles, sns, 'name', { val: 'Calibri' }));
                font.appendChild(el(styles, sns, 'family', { val: '2' }));
                fonts.appendChild(font);
                var count = fonts.getElementsByTagName('font').length;
                fonts.setAttribute('count', String(count));
                return count - 1;
            }
            function addXf(fontId) {
                var xfs = styles.getElementsByTagName('cellXfs')[0];
                var xf = el(styles, sns, 'xf', { numFmtId: '0', fontId: String(fontId), fillId: '0', borderId: '0', applyFont: '1', applyAlignment: '1' });
                xf.appendChild(el(styles, sns, 'alignment', { horizontal: 'center', vertical: 'center' }));
                xfs.appendChild(xf);
                var count = xfs.getElementsByTagName('xf').length;
                xfs.setAttribute('count', String(count));
                return count - 1;
            }
            var sName = addXf(addFont(14, true, 'FF163D70'));
            var sTitle = addXf(addFont(12, true, 'FF163D70'));
            var sDetail = addXf(addFont(9, false, 'FF374151'));

            var lines = [{ text: d.name, s: sName, ht: 22 }];
            (d.details || []).forEach(function (line) {
                lines.push({ text: line, s: sDetail });
            });
            lines.push({ text: '', s: sDetail });
            lines.push({ text: title, s: sTitle, ht: 18 });
            lines.push({ text: 'Generated on ' + stamp(), s: sDetail });
            lines.push({ text: '', s: sDetail });
            var n = lines.length;

            function colToNum(col) {
                var num = 0;
                for (var i = 0; i < col.length; i++) {
                    num = num * 26 + (col.charCodeAt(i) - 64);
                }
                return num;
            }
            function numToCol(num) {
                var col = '';
                while (num > 0) {
                    var m = (num - 1) % 26;
                    col = String.fromCharCode(65 + m) + col;
                    num = Math.floor((num - 1) / 26);
                }
                return col;
            }
            function shiftRef(ref) {
                return ref.replace(/([A-Z]+)(\d+)/g, function (all, col, row) {
                    return col + (parseInt(row, 10) + n);
                });
            }

            // Move the existing rows down (values, styles and number formats are kept as they are)
            var lastCol = 1;
            $('sheetData row', sheet).each(function () {
                this.setAttribute('r', String(parseInt(this.getAttribute('r'), 10) + n));
                $(this).children('c').each(function () {
                    var ref = this.getAttribute('r');
                    var m = /^([A-Z]+)\d+$/.exec(ref || '');
                    if (m) {
                        lastCol = Math.max(lastCol, colToNum(m[1]));
                    }
                    this.setAttribute('r', shiftRef(ref));
                });
            });
            $('mergeCells mergeCell', sheet).each(function () {
                this.setAttribute('ref', shiftRef(this.getAttribute('ref')));
            });
            $('autoFilter', sheet).each(function () {
                this.setAttribute('ref', shiftRef(this.getAttribute('ref')));
            });

            // Insert the letterhead rows, each merged across the report's columns
            var sheetData = sheet.getElementsByTagName('sheetData')[0];
            var first = sheetData.firstChild;
            var mergeCells = sheet.getElementsByTagName('mergeCells')[0];
            if (!mergeCells) {
                mergeCells = el(sheet, ns, 'mergeCells', { count: '0' });
                sheetData.parentNode.insertBefore(mergeCells, sheetData.nextSibling);
            }
            var last = numToCol(lastCol);
            lines.forEach(function (line, i) {
                var r = i + 1;
                var row = el(sheet, ns, 'row', { r: String(r) });
                if (line.ht) {
                    row.setAttribute('ht', String(line.ht));
                    row.setAttribute('customHeight', '1');
                }
                var c = el(sheet, ns, 'c', { t: 'inlineStr', r: 'A' + r, s: String(line.s) });
                var is = el(sheet, ns, 'is');
                var t = el(sheet, ns, 't');
                t.textContent = line.text;
                is.appendChild(t);
                c.appendChild(is);
                row.appendChild(c);
                sheetData.insertBefore(row, first);
                if (lastCol > 1) {
                    mergeCells.appendChild(el(sheet, ns, 'mergeCell', { ref: 'A' + r + ':' + last + r }));
                }
            });
            mergeCells.setAttribute('count', String(mergeCells.getElementsByTagName('mergeCell').length));
        }

        return {
            load: load,
            wrapAction: wrapAction,
            pdf: pdf,
            print: print,
            excel: excel
        };
    })();

    App.exportButtons = function (title, columns) {
        var exportOptions = { columns: columns || ':visible:not(.no-export)' };
        App.branding.load();
        return [
            // title: null - the report title goes into the branded rows; filename stays the report title as before
            { extend: 'excelHtml5', text: '<i class="fa-solid fa-file-excel me-1"></i>Excel', className: 'btn btn-sm btn-outline-success', title: null, filename: title, exportOptions: exportOptions,
                customize: function (xlsx) { App.branding.excel(xlsx, title); } },
            { extend: 'csvHtml5', text: '<i class="fa-solid fa-file-csv me-1"></i>CSV', className: 'btn btn-sm btn-outline-secondary', title: title, exportOptions: exportOptions },
            { extend: 'pdfHtml5', text: '<i class="fa-solid fa-file-pdf me-1"></i>PDF', className: 'btn btn-sm btn-outline-danger', title: title, orientation: 'landscape', pageSize: 'A4', exportOptions: exportOptions,
                action: App.branding.wrapAction('pdfHtml5'), customize: function (doc) { App.branding.pdf(doc, title); } },
            { extend: 'print', text: '<i class="fa-solid fa-print me-1"></i>Print', className: 'btn btn-sm btn-outline-primary', title: title, exportOptions: exportOptions,
                action: App.branding.wrapAction('print'), customize: function (win) { App.branding.print(win, title); } }
        ];
    };

    App.dataTable = function (selector, options) {
        options = options || {};
        var title = options.exportTitle || document.title;
        delete options.exportTitle;
        var defaults = {
            responsive: true,
            pageLength: 25,
            lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']],
            autoWidth: false,
            dom: "<'row g-2 align-items-center mb-2'<'col-md-6'B><'col-md-6'f>>" +
                 "<'row'<'col-12'tr>>" +
                 "<'row g-2 align-items-center mt-2'<'col-md-4'l><'col-md-4'i><'col-md-4'p>>",
            // dom.button.className replaces Buttons' default "btn btn-secondary" so our outline styles apply
            buttons: {
                dom: { button: { className: 'btn' } },
                buttons: options.noExport ? [] : App.exportButtons(title, options.exportColumns)
            },
            language: {
                search: '',
                searchPlaceholder: 'Search...',
                lengthMenu: 'Show _MENU_',
                emptyTable: 'No records found',
                zeroRecords: 'No matching records found',
                processing: '<span class="spinner-border spinner-border-sm me-2"></span>Loading...'
            }
        };
        delete options.noExport;
        delete options.exportColumns;
        return $(selector).DataTable($.extend(true, {}, defaults, options));
    };

    /* ---------------------------------------------------------------
       DOM ready
       ------------------------------------------------------------ */
    $(function () {
        // Flash messages rendered by the server
        var flashEl = document.getElementById('flashData');
        if (flashEl) {
            try {
                JSON.parse(flashEl.textContent || '[]').forEach(function (item) {
                    App.toast(item.message, item.type);
                });
            } catch (e) { /* ignore malformed flash data */ }
        }

        // Mobile sidebar
        $('#sidebarToggle').on('click', function () {
            $('body').toggleClass('sidebar-open');
        });
        $('#sidebarBackdrop').on('click', function () {
            $('body').removeClass('sidebar-open');
        });

        // Prevent double submission of normal (non-AJAX) forms
        $(document).on('submit', 'form:not([data-ajax])', function () {
            var $form = $(this);
            if ($form.data('submitted')) {
                return false;
            }
            $form.data('submitted', true);
            var $btn = $form.find('[type="submit"]').first();
            if ($btn.length && !$btn.is('[data-no-loading]')) {
                App.loading($btn, true, $btn.data('loading-text'));
            }
            return true;
        });

        // Confirm before following links/submitting forms marked with data-confirm
        $(document).on('click', '[data-confirm]', function (e) {
            var $el = $(this);
            if ($el.data('confirmed')) {
                return true;
            }
            e.preventDefault();
            App.confirm({
                title: $el.data('confirm-title') || 'Please confirm',
                message: $el.data('confirm'),
                confirmText: $el.data('confirm-button') || 'Yes, continue',
                variant: $el.data('confirm-variant') || 'danger'
            }).then(function () {
                $el.data('confirmed', true);
                if ($el.is('a')) {
                    window.location.href = $el.attr('href');
                } else {
                    $el.trigger('click');
                }
            }, function () { /* cancelled */ });
            return false;
        });

        // Notifications dropdown (loaded on open)
        $('#notificationBell').on('show.bs.dropdown', function () {
            var $list = $('#notificationMenu .notification-list');
            var url = $list.data('url');
            if (!url || $list.data('loaded')) {
                return;
            }
            $.ajax({ url: url, type: 'GET', suppressGlobalError: true }).done(function (res) {
                $list.data('loaded', true);
                if (!res || !res.data || !res.data.items || !res.data.items.length) {
                    return;
                }
                $list.empty();
                res.data.items.forEach(function (n) {
                    var $a = $('<a class="dropdown-item notification-item py-2"></a>')
                        .attr('href', n.link ? App.url(n.link) : '#');
                    $a.append($('<div class="small"></div>').addClass(n.is_read ? '' : 'fw-semibold').text(n.title));
                    $a.append($('<div class="small text-muted"></div>').text(n.message || ''));
                    $a.append($('<div class="small text-muted"></div>').text(n.created_at_label || ''));
                    $list.append($a);
                });
                if (res.data.unread > 0) {
                    $.ajax({ url: App.url('notifications/mark-read'), type: 'POST', suppressGlobalError: true }).done(function () {
                        $('#notificationBell .topbar-badge').remove();
                    });
                }
            });
        });

        // Show / hide password fields
        $(document).on('click', '[data-toggle-password]', function () {
            var $input = $($(this).data('toggle-password'));
            var show = $input.attr('type') === 'password';
            $input.attr('type', show ? 'text' : 'password');
            $(this).find('i').toggleClass('fa-eye', !show).toggleClass('fa-eye-slash', show);
            $(this).attr('aria-label', show ? 'Hide password' : 'Show password');
        });

        // Bootstrap tooltips
        if (window.bootstrap) {
            document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
                new window.bootstrap.Tooltip(el);
            });
        }
    });

    window.App = App;
})(window, window.jQuery);
