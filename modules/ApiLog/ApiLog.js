(function() {
    MyApp.renderMainTpl();
    MyApp.loadModuleCss('style.css');

    var logTable = null;

    function esc(value) {
        return $('<div>').text(value == null ? '' : value).html();
    }

    function methodBadge(method) {
        var map = { GET: 'success', POST: 'primary', PUT: 'warning', PATCH: 'info', DELETE: 'danger' };
        var color = map[method] || 'secondary';
        return '<span class="badge bg-label-' + color + '">' + esc(method) + '</span>';
    }

    function statusBadge(item) {
        var code = parseInt(item.http_status, 10);
        var color = (code >= 200 && code < 300) ? 'success' : ((code >= 400 && code < 500) ? 'warning' : 'danger');
        var badge = '<span class="badge bg-label-' + color + '">' + esc(item.http_status || '-') + '</span>';
        var text = item.response_status ? '<div class="text-muted small">' + esc(item.response_status) + '</div>' : '';
        return badge + text;
    }

    function durationBadge(duration) {
        var dur = parseInt(duration, 10) || 0;
        var color = dur < 100 ? 'success' : (dur <= 500 ? 'warning' : 'danger');
        return '<span class="badge bg-label-' + color + '">' + dur + ' ms</span>';
    }

    function loadSummary() {
        MyApp.ajax(['log', 'summary']).done(function(resp) {
            var row = resp.result || {};
            MyApp.$me('.total-request').text(row.total_request || 0);
            MyApp.$me('.total-success').text(row.total_success || 0);
            MyApp.$me('.total-error').text(row.total_error || 0);
            MyApp.$me('.avg-duration').text(row.avg_duration || 0);
        });
    }

    function reloadTable() {
        loadSummary();
        MyApp.ajax(['log', 'list']).done(function(resp) {
            var rows = resp.result || [];
            if (logTable) {
                logTable.clear().rows.add(rows).draw();
            }
        });
    }

    function initTable() {
        var dt = MyApp.$me('#table_api_log_list');
        if (!dt.length || !$.fn.DataTable) {
            return;
        }

        if ($.fn.DataTable.isDataTable(dt)) {
            dt.DataTable().destroy();
        }

        logTable = dt.DataTable({
            destroy: true,
            responsive: false,
            scrollX: true,
            pageLength: 10,
            lengthMenu: [[10, 25, 50, -1], [10, 25, 50, 'Semua']],
            order: [[1, 'desc']],
            columns: [
                {
                    data: null,
                    width: '48px',
                    className: 'text-center',
                    orderable: false,
                    searchable: false,
                    render: function(data, type, row, meta) {
                        if (meta && typeof meta.row !== 'undefined') {
                            return (meta.settings && meta.settings._iDisplayStart ? meta.settings._iDisplayStart : 0) + meta.row + 1;
                        }
                        return '';
                    }
                },
                {
                    data: null,
                    render: function(data, type, row) {
                        return '<div class="fw-semibold">' + esc(row.created_at || '-') + '</div>' +
                            '<div class="text-muted small">' + esc(row.client_name || 'Public/Unknown') + '</div>';
                    }
                },
                {
                    data: null,
                    render: function(data, type, row) {
                        return '<div class="d-flex align-items-center gap-2 mb-1">' +
                            methodBadge(row.http_method || 'GET') +
                            '<code>/' + esc(row.route || '-') + '</code>' +
                            '</div>' +
                            '<div class="text-muted small">IP: ' + esc(row.ip_address || '-') + '</div>';
                    }
                },
                {
                    data: null,
                    width: '120px',
                    className: 'text-center',
                    render: function(data, type, row) {
                        return statusBadge(row);
                    }
                },
                {
                    data: 'duration_ms',
                    width: '100px',
                    className: 'text-center',
                    render: function(data) {
                        return durationBadge(data);
                    }
                },
                {
                    data: 'user_agent',
                    render: function(data) {
                        var ua = esc(data || '-');
                        return '<span class="ua-text d-inline-block text-truncate" style="max-width: 250px;" data-bs-toggle="tooltip" title="' + ua + '">' + ua + '</span>';
                    }
                }
            ],
            language: {
                emptyTable: 'Belum ada log API',
                search: 'Cari:',
                lengthMenu: 'Tampilkan _MENU_',
                info: 'Ditampilkan _START_ - _END_ dari _TOTAL_ log',
                infoEmpty: 'Menampilkan 0 sampai 0 dari 0 log',
                infoFiltered: '(disaring dari _MAX_ total log)',
                paginate: {
                    first: '<i class="bx bx-chevrons-left"></i>',
                    previous: '<i class="bx bx-chevron-left"></i>',
                    next: '<i class="bx bx-chevron-right"></i>',
                    last: '<i class="bx bx-chevrons-right"></i>'
                }
            },
            drawCallback: function() {
                if (window.bootstrap && window.bootstrap.Tooltip) {
                    var els = [].slice.call(document.querySelectorAll('#table_api_log_list [data-bs-toggle="tooltip"]'));
                    els.map(function(el) {
                        return new bootstrap.Tooltip(el);
                    });
                }
            }
        });
    }

    MyApp.$me('.refresh-log').off('click.apilog').on('click.apilog', reloadTable);
    MyApp.$me('.search-log').off('input.apilog').on('input.apilog', function() {
        if (logTable) {
            logTable.search(this.value).draw();
        }
    });

    initTable();
    reloadTable();
})();

//# sourceURL=ApiLog.js
